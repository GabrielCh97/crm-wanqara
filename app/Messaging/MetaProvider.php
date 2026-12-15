<?php

namespace App\Messaging;

use App\Models\Channel;
use App\Models\ProviderSetting;
use App\Models\WebhookEvent;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Symfony\Component\HttpFoundation\Response;

/** WhatsApp Cloud API, Messenger e Instagram comparten una sola URL de callback. */
class MetaProvider implements MessagingProvider
{
    /** El "object" que Meta envía en cada webhook, por canal. */
    private const OBJECTS = [
        'whatsapp' => 'whatsapp_business_account',
        'messenger' => 'page',
        'instagram' => 'instagram',
    ];

    public function label(): string
    {
        return 'Meta';
    }

    public function channels(): array
    {
        return array_keys(self::OBJECTS);
    }

    public function handshake(Request $request, ProviderSetting $settings): Response
    {
        // PHP convierte "hub.mode" en "hub_mode".
        $mode = $request->query('hub_mode');
        $token = $request->query('hub_verify_token');
        $challenge = $request->query('hub_challenge');
        $expected = $settings->verifyToken();

        $logged = ['hub_mode' => $mode, 'hub_challenge' => $challenge];

        $valid = $mode === 'subscribe'
            && is_string($expected) && $expected !== ''
            && is_string($token) && hash_equals($expected, $token)
            && is_string($challenge);

        if (! $valid) {
            WebhookEvent::record($request, 'meta', WebhookEvent::VERIFICATION_FAILED, 403, $logged, 'Invalid mode or verify token');

            return response('Forbidden', 403);
        }

        WebhookEvent::record($request, 'meta', WebhookEvent::VERIFICATION, 200, $logged);
        Channel::whereIn('type', $this->channels())->update(['webhook_verified' => true]);

        return response($challenge, 200)->header('Content-Type', 'text/plain');
    }

    public function signatureError(Request $request, ProviderSetting $settings): ?string
    {
        $secret = $settings->appSecret();

        if ($secret === null) {
            // TODO: hacer obligatorio
            Log::warning('META_APP_SECRET is not set: Meta webhook accepted without signature check.');

            return null;
        }

        $signature = $request->header('X-Hub-Signature-256');
        $expected = 'sha256='.hash_hmac('sha256', $request->getContent(), $secret);

        return is_string($signature) && hash_equals($expected, $signature) ? null : 'Invalid X-Hub-Signature-256';
    }

    public function extract(array $payload): array
    {
        $object = $payload['object'] ?? null;
        $items = [];

        foreach ($payload['entry'] ?? [] as $entry) {
            if ($object === 'whatsapp_business_account') {
                foreach ($entry['changes'] ?? [] as $change) {
                    $value = $change['value'] ?? [];
                    $account = $value['metadata']['phone_number_id'] ?? null;

                    foreach ($value['messages'] ?? [] as $m) {
                        // Sin "from" si el usuario tiene username; from_user_id siempre llega.
                        $r = $m['referral'] ?? [];
                        $referral = $r ? [
                            'source' => $r['source_type'] ?? null,
                            'ad_id' => ($r['source_type'] ?? null) === 'ad' ? ($r['source_id'] ?? null) : null,
                            'ctwa_clid' => $r['ctwa_clid'] ?? null,
                        ] : [];
                        $items[] = EventItem::make('whatsapp', 'message', $m['id'] ?? null, $account, $m['from'] ?? $m['from_user_id'] ?? null, null, $m, $referral);
                    }
                    foreach ($value['statuses'] ?? [] as $s) {
                        $items[] = EventItem::make('whatsapp', 'status', $s['id'] ?? null, $account, $s['recipient_id'] ?? $s['recipient_user_id'] ?? null, $s['status'] ?? null, $s);
                    }
                }

                continue;
            }

            if ($object !== 'page' && $object !== 'instagram') {
                continue;
            }

            $channel = $object === 'page' ? 'messenger' : 'instagram';
            $account = isset($entry['id']) ? (string) $entry['id'] : null;

            foreach ($entry['messaging'] ?? [] as $msg) {
                $sender = $msg['sender']['id'] ?? null;

                // Entregas, lecturas y reacciones quedan solo en webhook_events.
                if (isset($msg['message']['mid'])) {
                    $r = $msg['message']['referral'] ?? $msg['referral'] ?? [];
                    $items[] = EventItem::make($channel, 'message', $msg['message']['mid'], $account, $sender, null, $msg, self::referral($r));

                    continue;
                }

                // Postback de un hilo nuevo o messaging_referrals suelto (incluye LEAD_COMPLETE).
                $r = $msg['postback']['referral'] ?? $msg['referral'] ?? null;
                if (is_array($r)) {
                    $id = $msg['postback']['mid'] ?? 'sha1:'.sha1((string) json_encode($msg));
                    $items[] = EventItem::make($channel, 'referral', $id, $account, $sender, null, $msg, self::referral($r));
                }
            }

            foreach ($entry['changes'] ?? [] as $change) {
                $value = $change['value'] ?? [];
                $field = $change['field'] ?? null;

                $commentId = match (true) {
                    $object === 'page' && $field === 'feed' && ($value['item'] ?? null) === 'comment' => $value['comment_id'] ?? null,
                    // Business Login envía value.id; Facebook Login for Business, value.comment_id.
                    $object === 'instagram' && $field === 'comments' => $value['comment_id'] ?? $value['id'] ?? null,
                    default => null,
                };

                $items[] = EventItem::make($channel, 'comment', $commentId, $account, $value['from']['id'] ?? null, null, $value);
            }
        }

        return array_values(array_filter($items));
    }

    /**
     * @param  array<mixed>  $r
     * @return array{source?: mixed, ad_id?: mixed, ref?: mixed}
     */
    private static function referral(array $r): array
    {
        return $r ? [
            // Meta envía "ADS"; se guarda "ad" como WhatsApp y TikTok.
            'source' => ($r['source'] ?? null) === 'ADS' ? 'ad' : strtolower((string) ($r['source'] ?? '')),
            'ad_id' => $r['ad_id'] ?? null,
            'ref' => $r['ref'] ?? null,
        ] : [];
    }

    public function credentialRules(): array
    {
        return [
            'verify_token' => ['required', 'string', 'min:8', 'max:255'],
            'app_secret' => ['nullable', 'string', 'max:255'],
        ];
    }

    public function scopeEvents(Builder $query, string $channel): void
    {
        // Los eventos sin "object" (verificación, firma inválida) son de la URL compartida.
        $query->where(fn (Builder $q) => $q
            ->where('payload->object', self::OBJECTS[$channel])
            ->orWhereNull('payload->object'));
    }
}
