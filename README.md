# Bloom

A full-screen, auto-advancing social media reader for Mastodon and Bluesky. Designed to run on a display — posts cycle through one at a time with animated text and a countdown timer, pulling from all your connected accounts into a single merged feed.

![Feed screenshot placeholder](docs/screenshot.png)

## Features

- Connect Mastodon and Bluesky accounts (multiple providers supported simultaneously)
- Posts auto-advance every 8 seconds, after the word animation completes
- Animated text display with randomised GSAP templates (blockTilt, spiral, stackFlip, arc)
- Media backgrounds for image posts
- Reply context shown as a quote above the reply body
- Long URLs truncated to keep the display readable
- Hashtags shown as pills beside the post ([how hashtags are handled](docs/hashtags.md))
- Pause/resume with the in-feed button
- Progress bar counts down to the next post
- Two feed modes: Loop recent goes round your recent posts, and Keep up plays them oldest first and then stays live

## Stack

| Layer | Technology |
|---|---|
| Backend | PHP 8.3 / Laravel 13 |
| Frontend | React 19 / TypeScript / Vite 8 |
| Routing | Inertia.js v3 |
| Animation | GSAP 3 + SplitText |
| Database | SQLite (default) |

## Requirements

- PHP 8.3+
- Composer
- Node.js 20+
- A Mastodon account and/or a Bluesky account

## Installation

```bash
git clone https://github.com/aquarion/bloom.git
cd bloom

composer install
npm install

cp .env.example .env
php artisan key:generate

php artisan migrate
```

## Running

```bash
# Start the Laravel dev server
php artisan serve

# In a separate terminal, start Vite
npm run dev
```

Then open [http://localhost:8000](http://localhost:8000), register an account, and connect your social accounts via **Settings → Manage Accounts**.

Alternatively, `./vendor/bin/sail up` brings up the app, MySQL, MariaDB, Redis, Mailpit, and a Vite dev server as Docker services (see `docker-compose.yml`).

### Cloudflare tunnel (optional, dev-only)

`sail up` also starts a `cloudflared` service that proxies `bloom.istic.dev` / `vite-bloom.istic.dev` to the `app`/`vite` services, for sharing your local instance (e.g. testing OAuth callbacks that need a real HTTPS hostname). It needs a one-time, per-machine tunnel setup — until then it just loops logging an origin-cert error, which is harmless:

```bash
docker compose run --rm --no-deps --entrypoint cloudflared cloudflared tunnel login
docker compose run --rm --no-deps --entrypoint cloudflared cloudflared tunnel create bloom
docker compose run --rm --no-deps --entrypoint cloudflared cloudflared tunnel route dns bloom bloom.istic.dev
docker compose run --rm --no-deps --entrypoint cloudflared cloudflared tunnel route dns bloom vite-bloom.istic.dev
```

Then fill in the real tunnel UUID and credentials filename in `docker/cloudflared/config.yml` (replacing the `<TUNNEL_UUID>` placeholders). Credentials live in `docker/cloudflared/data/` (gitignored, bind-mounted into the container).

`cloudflared tunnel login` scopes the resulting cert to a *single* zone you pick in the browser flow — if you've logged in before for a different project, `tunnel route dns` will silently write into whatever zone that old cert is scoped to instead of `istic.dev` (showing up as a nested hostname like `bloom.istic.dev.<other-zone>`). Check which zone `docker/cloudflared/data/cert.pem` is actually scoped to before assuming the DNS records landed correctly.

Vite's dev-server origin and HMR default to `localhost`, which a page served over the tunnel's HTTPS can't load (mixed content) — set `CLOUDFLARE_VITE_HOSTNAME=vite-bloom.istic.dev` in `.env` to point them at the tunnel instead (see `.env.example`; pattern ported from `istic/alchemistic`).

The app itself still thinks it's plain HTTP unless you also set `APP_URL=https://bloom.istic.dev` and `OCTANE_HTTPS=true` in `.env` — without that, Mastodon OAuth callbacks get generated as `http://`, and passkey login breaks outright (`WebAuthnService` derives its relying-party ID from `APP_URL`'s host, so it won't match the tunnel's actual origin). Recreate the `app` and `vite` containers after changing any of these.

## Connecting accounts

### Mastodon

Enter your instance URL (e.g. `https://fosstodon.org`) on the Manage Accounts page. You'll be redirected through OAuth on your instance and returned automatically.

### Bluesky

Enter your handle on the Manage Accounts page. You'll be asked to approve Bloom on your own Bluesky server, then returned automatically. This works for accounts on any server that supports OAuth, not only bsky.social.

This needs a key for your copy of Bloom. Create one with `php artisan bluesky:oauth-key` and add it to `.env`. Bloom also has to be reachable at a public `https://` address, because Bluesky servers fetch its details from there.

You can use an [app password](https://bsky.app/settings/app-passwords) (not your main password) instead. Without a key, that's the only option. Accounts connected with an app password have a "Convert to OAuth" button, which keeps their feeds and settings.

## Running tests

```bash
# PHP tests
php artisan test

# JavaScript tests
npx vitest run
```

## Contributing

Issues and pull requests are welcome. Please open an issue before starting larger pieces of work.

- [Report a bug or request a feature](https://github.com/aquarion/bloom/issues/new)
- [View open issues](https://github.com/aquarion/bloom/issues)
