<?php

namespace App\Socialite\Bluesky;

/**
 * Builds query strings the way atproto expects: lists repeat their name (actors=a&actors=b),
 * where PHP would write actors[0]=a&actors[1]=b.
 */
final class AtprotoQuery
{
    /**
     * @param  array<string, string|int|array<int, string>>  $params
     */
    public static function encode(array $params): string
    {
        $pairs = [];

        foreach ($params as $name => $values) {
            foreach ((array) $values as $value) {
                $pairs[] = rawurlencode($name).'='.rawurlencode((string) $value);
            }
        }

        return implode('&', $pairs);
    }
}
