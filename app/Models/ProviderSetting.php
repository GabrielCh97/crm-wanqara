<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * Credenciales por proveedor; tienen prioridad sobre services.<proveedor>.* del .env.
 *
 * @property int $id
 * @property string $provider
 * @property string|null $verify_token
 * @property string|null $app_secret
 */
class ProviderSetting extends Model
{
    protected $guarded = [];

    protected function casts(): array
    {
        return [
            'verify_token' => 'encrypted',
            'app_secret' => 'encrypted',
        ];
    }

    public static function for(string $provider): self
    {
        return self::query()->firstOrNew(['provider' => $provider]);
    }

    public function verifyToken(): ?string
    {
        return self::pick($this->verify_token, config("services.{$this->provider}.verify_token"));
    }

    public function appSecret(): ?string
    {
        return self::pick($this->app_secret, config("services.{$this->provider}.app_secret"));
    }

    public function appSecretSource(): ?string
    {
        return filled($this->app_secret) ? 'database' : ($this->appSecret() !== null ? 'env' : null);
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
