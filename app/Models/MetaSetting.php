<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * Meta credentials saved from the Integrations page. They take priority over META_* in .env.
 *
 * @property int $id
 * @property string|null $verify_token
 * @property string|null $app_secret
 */
class MetaSetting extends Model
{
    protected $guarded = [];

    protected function casts(): array
    {
        return [
            'verify_token' => 'encrypted',
            'app_secret' => 'encrypted',
        ];
    }

    public static function current(): self
    {
        return self::query()->firstOrNew();
    }

    public static function verifyToken(): ?string
    {
        return self::pick(self::current()->verify_token, config('services.meta.verify_token'));
    }

    public static function appSecret(): ?string
    {
        return self::pick(self::current()->app_secret, config('services.meta.app_secret'));
    }

    private static function pick(mixed $saved, mixed $env): ?string
    {
        foreach ([$saved, $env] as $value) {
            if (is_string($value) && $value !== '') {
                return $value;
            }
        }

        return null;
    }
}
