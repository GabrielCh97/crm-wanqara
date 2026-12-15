<?php

namespace App\Messaging;

use App\Models\Channel;
use App\Models\Message;
use App\Models\ProviderSetting;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use RuntimeException;
use Symfony\Component\HttpFoundation\Response;

/** TikTok Business Messaging: sin handshake GET; firma "TikTok-Signature: t=...,s=...". */
class TikTokProvider implements MessagingProvider
{
    /** Margen para el timestamp de la firma (TikTok no fija uno). */
    private const TOLERANCE_SECONDS = 300;

    /** Evento => kind que se guarda. */
    private const INCOMING_EVENTS = [
        'im_receive_msg' => 'message',
        'im_receive_msg_eu' => 'message',
        'im_referral_msg' => 'referral',
    ];

    public function label(): string
    {
        return 'TikTok';
    }

    public function channels(): array
    {
        return ['tiktok'];
    }

    public function handshake(Request $request, ProviderSetting $settings): ?Response
    {
        return null;
    }

    public function signatureError(Request $request, ProviderSetting $settings): ?string
    {
        $secret = $settings->appSecret();

        if ($secret === null) {
            return 'TikTok client secret is not configured';
        }

        $parts = [];
        foreach (explode(',', (string) $request->header('TikTok-Signature')) as $part) {
            [$key, $value] = array_pad(explode('=', trim($part), 2), 2, '');
            $parts[$key] = $value;
        }

        $timestamp = $parts['t'] ?? '';
        $signature = $parts['s'] ?? '';

        if (! ctype_digit($timestamp) || $signature === '') {
            return 'Missing TikTok-Signature';
        }

        if (abs(time() - (int) $timestamp) > self::TOLERANCE_SECONDS) {
            return 'TikTok-Signature timestamp is too old';
        }

        $expected = hash_hmac('sha256', $timestamp.'.'.$request->getContent(), $secret);

        return hash_equals($expected, $signature) ? null : 'Invalid TikTok-Signature';
    }

    public function extract(array $payload): array
    {
        $kind = self::INCOMING_EVENTS[$payload['event'] ?? ''] ?? null;
        if ($kind === null) {
            return [];
        }

        // "content" es un JSON en texto; user_openid es la cuenta Business (business_id).
        $content = json_decode((string) ($payload['content'] ?? ''), true);
        $content = is_array($content) ? $content : [];

        // Sin message_id (evento _eu o referral), el hash deduplica reentregas idénticas.
        $id = $content['message_id'] ?? 'sha1:'.sha1((string) json_encode($payload));

        $r = $content['referral'] ?? [];
        $referral = $r ? [
            'source' => $r['source'] ?? null,
            'ad_id' => $r['ad']['ad_id'] ?? null,
            'ref' => $r['short_link']['ref'] ?? null,
        ] : [];

        return array_values(array_filter([
            EventItem::make('tiktok', $kind, $id, $payload['user_openid'] ?? null, $content['from_user']['id'] ?? null, null, $payload, $referral, content: $kind === 'message' ? self::content($content) : []),
        ]));
    }

    /**
     * shortcut: solo texto; adjuntos de TikTok quedan como "no soportado" hasta tener payloads reales para mapearlos.
     *
     * @param  array<mixed>  $content
     * @return list<array{type: string, body?: ?string}>
     */
    private static function content(array $content): array
    {
        $text = $content['text']['body'] ?? $content['text'] ?? null;

        return [is_string($text) ? ['type' => 'text', 'body' => $text] : ['type' => 'unsupported']];
    }

    public function send(Channel $channel, Message $message): string
    {
        throw new RuntimeException('Responder por TikTok aún no está disponible.');
    }

    public function downloadMedia(Channel $channel, array $media): array
    {
        throw new RuntimeException('Los adjuntos de TikTok aún no están disponibles.');
    }

    public function credentialRules(): array
    {
        return ['app_secret' => ['nullable', 'string', 'max:255']];
    }

    public function scopeEvents(Builder $query, string $channel): void {}
}
