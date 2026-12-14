<?php

namespace App\Http\Controllers\Webhooks;

use App\Http\Controllers\Controller;
use App\Jobs\ProcessMetaWebhook;
use App\Models\MetaChannel;
use App\Models\MetaSetting;
use App\Models\WebhookEvent;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Log;

/**
 * Single callback URL for WhatsApp Cloud API, Messenger and Instagram.
 * Keep this fast: validate, store raw, queue. All parsing happens in ProcessMetaWebhook.
 */
class MetaWebhookController extends Controller
{
    /** GET: Meta's subscription handshake. */
    public function verify(Request $request): Response
    {
        // PHP turns "hub.mode" into "hub_mode" when parsing the query string.
        $mode = $request->query('hub_mode');
        $token = $request->query('hub_verify_token');
        $challenge = $request->query('hub_challenge');
        $expected = MetaSetting::verifyToken();

        $logged = ['hub_mode' => $mode, 'hub_challenge' => $challenge];

        $valid = $mode === 'subscribe'
            && is_string($expected) && $expected !== ''
            && is_string($token) && hash_equals($expected, $token)
            && is_string($challenge);

        if (! $valid) {
            WebhookEvent::record($request, WebhookEvent::VERIFICATION_FAILED, 403, $logged, 'Invalid mode or verify token');

            return response('Forbidden', 403);
        }

        WebhookEvent::record($request, WebhookEvent::VERIFICATION, 200, $logged);
        // One callback URL per Meta app, so the handshake covers every registered channel.
        MetaChannel::query()->update(['webhook_verified' => true]);

        return response($challenge, 200)->header('Content-Type', 'text/plain');
    }

    /** POST: event notifications. */
    public function receive(Request $request): Response
    {
        $raw = $request->getContent();
        $payload = json_decode($raw, true);
        $payload = is_array($payload) ? $payload : null;

        $secret = MetaSetting::appSecret();

        if ($secret !== null) {
            $signature = $request->header('X-Hub-Signature-256');
            $expected = 'sha256='.hash_hmac('sha256', $raw, $secret);

            if (! is_string($signature) || ! hash_equals($expected, $signature)) {
                WebhookEvent::record($request, WebhookEvent::BAD_SIGNATURE, 401, $payload, 'Invalid X-Hub-Signature-256');

                return response('Invalid signature', 401);
            }
        } else {
            // TODO: hacer obligatorio
            Log::warning('META_APP_SECRET is not set: Meta webhook accepted without signature check.');
        }

        if ($payload === null) {
            WebhookEvent::record($request, WebhookEvent::INCOMING, 400, null, 'Body is not a JSON object');

            return response('Invalid payload', 400);
        }

        $event = WebhookEvent::record($request, WebhookEvent::INCOMING, 200, $payload);
        ProcessMetaWebhook::dispatch($event->id);

        return response('EVENT_RECEIVED', 200);
    }
}
