<?php

namespace App\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;

/**
 * Registro crudo de cada llamada a un webhook.
 *
 * @property int $id
 * @property string $event_type
 * @property string|null $provider meta | tiktok
 * @property string|null $source_ip
 * @property string|null $http_method
 * @property string|null $request_path
 * @property int|null $response_status
 * @property bool $success
 * @property string|null $error_message
 * @property bool $processed
 * @property array<mixed>|null $payload
 * @property CarbonImmutable|null $created_at
 */
class WebhookEvent extends Model
{
    public const VERIFICATION = 'webhook_verification';

    public const VERIFICATION_FAILED = 'webhook_verification_failed';

    public const INCOMING = 'webhook_incoming';

    public const BAD_SIGNATURE = 'webhook_bad_signature';

    public const PROCESSING_ERROR = 'webhook_processing_error';

    public const UPDATED_AT = null;

    protected $guarded = [];

    protected function casts(): array
    {
        return [
            'success' => 'boolean',
            'processed' => 'boolean',
            'payload' => 'array',
        ];
    }

    /**
     * @param  array<mixed>|null  $payload  Nunca incluir tokens ni secretos.
     */
    public static function record(Request $request, string $provider, string $type, int $status, ?array $payload, ?string $error = null): self
    {
        return self::create([
            'event_type' => $type,
            'provider' => $provider,
            'source_ip' => $request->ip(),
            'http_method' => $request->method(),
            'request_path' => $request->path(),
            'response_status' => $status,
            'success' => $status < 400,
            'error_message' => $error,
            'payload' => $payload,
        ]);
    }
}
