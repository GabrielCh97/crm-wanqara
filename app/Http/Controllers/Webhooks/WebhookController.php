<?php

namespace App\Http\Controllers\Webhooks;

use App\Http\Controllers\Controller;
use App\Jobs\ProcessWebhook;
use App\Messaging\ProviderRegistry;
use App\Models\ProviderSetting;
use App\Models\WebhookEvent;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** Rápido a propósito: validar, guardar crudo y encolar. El análisis ocurre en ProcessWebhook. */
class WebhookController extends Controller
{
    public function verify(Request $request, string $provider): Response
    {
        return ProviderRegistry::get($provider)->handshake($request, ProviderSetting::for($provider))
            ?? abort(404);
    }

    public function receive(Request $request, string $provider): Response
    {
        $payload = json_decode($request->getContent(), true);
        $payload = is_array($payload) ? $payload : null;

        $error = ProviderRegistry::get($provider)->signatureError($request, ProviderSetting::for($provider));

        if ($error !== null) {
            WebhookEvent::record($request, $provider, WebhookEvent::BAD_SIGNATURE, 401, $payload, $error);

            return response('Invalid signature', 401);
        }

        if ($payload === null) {
            WebhookEvent::record($request, $provider, WebhookEvent::INCOMING, 400, null, 'Body is not a JSON object');

            return response('Invalid payload', 400);
        }

        $event = WebhookEvent::record($request, $provider, WebhookEvent::INCOMING, 200, $payload);
        ProcessWebhook::dispatch($event->id);

        return response('EVENT_RECEIVED', 200);
    }
}
