<?php

namespace App\Messaging;

use InvalidArgumentException;

/** Elige la estrategia según el proveedor o el canal. */
final class ProviderRegistry
{
    /** @var array<string, class-string<MessagingProvider>> */
    private const PROVIDERS = [
        'meta' => MetaProvider::class,
        'tiktok' => TikTokProvider::class,
    ];

    /** @return list<string> */
    public static function keys(): array
    {
        return array_keys(self::PROVIDERS);
    }

    /** @return list<string> */
    public static function channelTypes(): array
    {
        return array_merge(...array_map(fn (string $key) => self::get($key)->channels(), self::keys()));
    }

    public static function get(string $key): MessagingProvider
    {
        $class = self::PROVIDERS[$key] ?? throw new InvalidArgumentException("Unknown messaging provider [{$key}].");

        return app($class);
    }

    public static function keyForChannel(string $channel): string
    {
        foreach (self::keys() as $key) {
            if (in_array($channel, self::get($key)->channels(), true)) {
                return $key;
            }
        }

        throw new InvalidArgumentException("Unknown channel type [{$channel}].");
    }
}
