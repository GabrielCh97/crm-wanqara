<?php

namespace App\Messaging;

use App\Models\Channel;
use App\Models\Message;
use App\Models\ProviderSetting;
use App\Models\WebhookEvent;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use RuntimeException;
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
                    // Nombre de perfil de quien escribe, por wa_id.
                    $names = collect($value['contacts'] ?? [])->mapWithKeys(fn ($c) => [$c['wa_id'] ?? '' => $c['profile']['name'] ?? null]);

                    foreach ($value['messages'] ?? [] as $m) {
                        // Sin "from" si el usuario tiene username; from_user_id siempre llega.
                        $r = $m['referral'] ?? [];
                        $referral = $r ? [
                            'source' => $r['source_type'] ?? null,
                            'ad_id' => ($r['source_type'] ?? null) === 'ad' ? ($r['source_id'] ?? null) : null,
                            'ctwa_clid' => $r['ctwa_clid'] ?? null,
                        ] : [];
                        $contact = ['name' => $names[$m['from'] ?? ''] ?? null, 'phone' => isset($m['from']) ? '+'.$m['from'] : null];
                        $items[] = EventItem::make('whatsapp', 'message', $m['id'] ?? null, $account, $m['from'] ?? $m['from_user_id'] ?? null, null, $m, $referral, $contact, self::whatsappContent($m));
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
                    $content = self::messengerContent($msg['message']);

                    // Eco: lo envió el negocio (desde el CRM o la bandeja de Meta); el cliente es el destinatario.
                    if ($msg['message']['is_echo'] ?? false) {
                        $items[] = EventItem::make($channel, 'echo', $msg['message']['mid'], $account, $msg['recipient']['id'] ?? null, null, $msg, content: $content);

                        continue;
                    }

                    $r = $msg['message']['referral'] ?? $msg['referral'] ?? [];
                    $items[] = EventItem::make($channel, 'message', $msg['message']['mid'], $account, $sender, null, $msg, self::referral($r), content: $content);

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

    /**
     * @param  array<mixed>  $m  mensaje de WhatsApp Cloud API
     * @return list<array{type: string, body?: ?string, media?: ?array<string, ?string>}>
     */
    private static function whatsappContent(array $m): array
    {
        $type = $m['type'] ?? null;

        return match ($type) {
            'text' => [['type' => 'text', 'body' => $m['text']['body'] ?? null]],
            'image', 'video', 'audio', 'document', 'sticker' => [[
                'type' => $type,
                'body' => $m[$type]['caption'] ?? null,
                'media' => ['id' => $m[$type]['id'] ?? null, 'mime' => $m[$type]['mime_type'] ?? null, 'name' => $m[$type]['filename'] ?? null],
            ]],
            'location' => [['type' => 'location', 'body' => self::location($m['location'] ?? [], 'latitude', 'longitude')]],
            'button' => [['type' => 'text', 'body' => $m['button']['text'] ?? null]],
            'interactive' => [['type' => 'text', 'body' => $m['interactive']['button_reply']['title'] ?? $m['interactive']['list_reply']['title'] ?? null]],
            'reaction' => [], // no es un mensaje nuevo
            default => [['type' => 'unsupported']],
        };
    }

    /**
     * @param  array<mixed>  $message  "message" de Messenger o Instagram
     * @return list<array{type: string, body?: ?string, media?: ?array<string, ?string>}>
     */
    private static function messengerContent(array $message): array
    {
        $parts = [];

        foreach ($message['attachments'] ?? [] as $a) {
            $url = $a['payload']['url'] ?? null;
            $parts[] = match ($a['type'] ?? null) {
                'image', 'video', 'audio' => ['type' => $a['type'], 'media' => ['url' => $url]],
                'file' => ['type' => 'document', 'media' => ['url' => $url]],
                'location' => ['type' => 'location', 'body' => self::location($a['payload']['coordinates'] ?? [], 'lat', 'long')],
                // share, story_mention, reel, fallback...: se muestra el enlace si lo hay.
                default => ['type' => 'unsupported', 'body' => $url],
            };
        }

        if (isset($message['text'])) {
            $parts[] = ['type' => 'text', 'body' => (string) $message['text']];
        }

        return $parts ?: [['type' => 'unsupported']];
    }

    /** @param array<mixed> $l */
    private static function location(array $l, string $lat, string $lng): string
    {
        $label = trim(($l['name'] ?? '').' '.($l['address'] ?? ''));

        return trim($label.' https://maps.google.com/?q='.($l[$lat] ?? '').','.($l[$lng] ?? ''));
    }

    public function send(Channel $channel, Message $message): string
    {
        $base = 'https://graph.facebook.com/'.config('services.meta.graph_version');
        $token = $channel->access_token ?: throw new RuntimeException('El canal no tiene token de acceso. Configúralo en Integraciones.');
        $http = fn () => Http::withToken($token)->acceptJson()->timeout(60);

        if ($channel->type === 'whatsapp') {
            $payload = ['messaging_product' => 'whatsapp', 'to' => $message->contact_id, 'type' => $message->type];

            if ($message->type === 'text') {
                $payload['text'] = ['body' => $message->body, 'preview_url' => true];
            } else {
                // WhatsApp no descarga de URLs privadas: se sube el archivo y se envía su id.
                $mediaId = $http()
                    ->attach('file', Storage::get($message->media_path), $message->media_name ?? basename($message->media_path), ['Content-Type' => $message->media_mime])
                    ->post("{$base}/{$channel->external_id}/media", ['messaging_product' => 'whatsapp', 'type' => $message->media_mime])
                    ->throw()->json('id');

                $payload[$message->type] = array_filter([
                    'id' => $mediaId,
                    'caption' => in_array($message->type, ['image', 'video', 'document'], true) ? $message->body : null,
                    'filename' => $message->type === 'document' ? $message->media_name : null,
                ]);
            }

            return (string) $http()->post("{$base}/{$channel->external_id}/messages", $payload)->throw()->json('messages.0.id');
        }

        // Messenger e Instagram descargan el adjunto desde una URL firmada de este CRM (APP_URL debe ser pública).
        $content = $message->type === 'text'
            ? ['text' => $message->body]
            : ['attachment' => ['type' => $message->type === 'document' ? 'file' : $message->type, 'payload' => ['url' => $message->publicMediaUrl(), 'is_reusable' => false]]];

        return (string) $http()->post("{$base}/".($channel->facebook_page_id ?: $channel->external_id).'/messages', [
            'recipient' => ['id' => $message->contact_id],
            'messaging_type' => 'RESPONSE',
            'message' => $content,
        ])->throw()->json('message_id');
    }

    public function downloadMedia(Channel $channel, array $media): array
    {
        if (isset($media['url'])) {
            $response = Http::timeout(60)->get($media['url'])->throw();

            return [$response->body(), $response->header('Content-Type') ?: null];
        }

        // WhatsApp: el id da una URL temporal que también exige el token.
        $token = $channel->access_token ?: throw new RuntimeException('El canal no tiene token de acceso.');
        $info = Http::withToken($token)->get('https://graph.facebook.com/'.config('services.meta.graph_version').'/'.$media['id'])->throw()->json();
        $response = Http::withToken($token)->timeout(60)->get($info['url'])->throw();

        return [$response->body(), $info['mime_type'] ?? ($response->header('Content-Type') ?: null)];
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
