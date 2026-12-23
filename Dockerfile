ARG PHP_VERSION=8.4

FROM node:26-alpine@sha256:2d984a15c9b54fd0aeb608b8e0d0d83529eb34d2966db27a1fb4f1edc3d298a3 AS node-deps
WORKDIR /var/www/html
COPY package.json package-lock.json ./
RUN npm ci

# Deliberately NOT pinned by digest: dunglas/frankenphp republishes this tag
# roughly weekly with PHP patch and Alpine security fixes, and we want every
# build to pick those up. The cost is that a republish invalidates the layer
# cache below. A digest pin was tried (#259) but Dependabot stopped bumping it
# and the image went three months stale.
# .php-version is the source of truth: CI passes it as --build-arg
# PHP_VERSION. The default below only serves docker-compose and local builds,
# which can't read that file, so CI fails if the two disagree. Because the tag
# is built from an ARG, Dependabot won't bump it; PHP upgrades are a
# .php-version change.
FROM dunglas/frankenphp:1-php${PHP_VERSION}-alpine AS build
WORKDIR /var/www/html

ARG APP_ENV=production
ARG APP_NAME=Bloom
ARG APP_VERSION=dev
ARG APP_PR_NUMBER=
ARG APP_BRANCH=
ARG VITE_OTEL_EXPORTER_OTLP_ENDPOINT=

# redis is pinned because 6.4.0 added a build option (phpser) that this base
# image's install-php-extensions (2.13.4) answers wrongly, so the build fails:
# https://github.com/mlocati/docker-php-extension-installer/issues/1414
# Unpin it once the base image ships an installer that handles 6.4.0.
RUN apk add --no-cache git unzip \
    && install-php-extensions pdo_mysql pdo_sqlite redis-6.3.0 pcntl opcache opentelemetry

# Copy the exact Node 26 binaries from the node-deps stage so that npm ci
# and npm run build use the same toolchain (wayfinder needs PHP at build time,
# so the Vite build must run here where PHP is available).
# npm/npx are symlinks in the node image; copy the package then recreate them
# so the relative require() paths inside npm-cli.js resolve correctly.
COPY --from=node-deps /usr/local/bin/node /usr/local/bin/node
COPY --from=node-deps /usr/local/lib/node_modules/npm /usr/local/lib/node_modules/npm
RUN ln -sf /usr/local/lib/node_modules/npm/bin/npm-cli.js /usr/local/bin/npm \
    && ln -sf /usr/local/lib/node_modules/npm/bin/npx-cli.js /usr/local/bin/npx

COPY --from=composer:2.9@sha256:b09bccd91a78fe8a9ab4b33d707b862e8fe54fec17782e32683ad2a69c46867d /usr/bin/composer /usr/bin/composer

COPY composer.json composer.lock ./
RUN composer install --no-dev --optimize-autoloader --no-scripts --no-interaction

COPY --from=node-deps /var/www/html/node_modules node_modules
COPY . .
RUN mkdir -p bootstrap/cache storage/framework/sessions storage/framework/views storage/framework/cache storage/logs \
    && cp .env.example .env \
    && php artisan key:generate --force \
    && php artisan package:discover --ansi \
    && APP_ENV=$APP_ENV VITE_APP_NAME=$APP_NAME VITE_APP_VERSION=$APP_VERSION VITE_APP_ENV=$APP_ENV VITE_APP_PR_NUMBER=$APP_PR_NUMBER VITE_APP_BRANCH=$APP_BRANCH VITE_OTEL_EXPORTER_OTLP_ENDPOINT=$VITE_OTEL_EXPORTER_OTLP_ENDPOINT npm run build \
    && rm .env \
    && chown -R 1000:1000 node_modules vendor bootstrap/cache

# The `build` stage above still has PHP, vendor/ and node_modules/ in one
# place, which is exactly what the Vite dev server needs (the Wayfinder
# plugin shells out to `php artisan wayfinder:generate` on file changes).
# docker-compose's `vite` service targets that stage directly instead of
# duplicating it, running as uid 1000 (see the chown above) so Wayfinder
# and the icon-generation plugin don't write root-owned files into the
# bind-mounted checkout. Everything from here down is production-image-only.
FROM build AS app
RUN rm -rf node_modules

RUN chown -R www-data:www-data storage bootstrap/cache public vendor \
    && chmod -R 775 storage \
    # bootstrap/cache is anonymous-volumed (not bind-mounted) in local dev
    # (see docker-compose.yml) specifically so container writes never leak
    # container-resolved config into the host's own bootstrap/cache. That
    # volume keeps this layer's www-data ownership, but the dev container runs
    # as the host checkout's uid instead — world-writable so entrypoint.sh's
    # config:cache/view:cache still succeed regardless of which uid runs it.
    && chmod -R 777 bootstrap/cache

# The base image points XDG_CONFIG_HOME/XDG_DATA_HOME at /config and /data for
# Caddy's own config, owned by whatever uid built the image. docker-compose
# overrides the container's user to the host checkout's uid:gid for local dev
# (see docker-compose.yml), which doesn't match and can't chown /config or
# /data itself (not root). Point both at storage/, which is already writable
# in every case: chowned to www-data above for the built image, and matching
# the host uid via the bind mount locally. Fixes Caddy's "unable to autosave
# config"/"could not clean default/global storage" warnings and `artisan
# tinker` (psysh) failing to write its history.
ENV XDG_CONFIG_HOME=/var/www/html/storage/framework/xdg-config
ENV XDG_DATA_HOME=/var/www/html/storage/framework/xdg-data

COPY docker/entrypoint.sh /entrypoint.sh
RUN chmod +x /entrypoint.sh

USER www-data

ENV OCTANE_PORT=8000
EXPOSE ${OCTANE_PORT}

ENV APP_VERSION=$APP_VERSION
ENV APP_PR_NUMBER=$APP_PR_NUMBER
ENV APP_BRANCH=$APP_BRANCH

ENV OTEL_RESOURCE_ATTRIBUTES="service.version=$APP_VERSION,service.environment=$APP_ENV,service.name=$APP_NAME,service.revision=$APP_PR_NUMBER,service.branch=$APP_BRANCH"

LABEL org.opencontainers.image.version=$APP_VERSION \
      org.opencontainers.image.revision=$APP_PR_NUMBER \
      org.opencontainers.image.ref.name=$APP_BRANCH

ENTRYPOINT ["/entrypoint.sh"]
