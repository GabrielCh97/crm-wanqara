<?php

namespace App\Http\Controllers\Integrations;

use App\Http\Controllers\Controller;
use App\Models\MetaChannel;
use App\Models\MetaSetting;
use App\Models\WebhookEvent;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

class MetaIntegrationController extends Controller
{
    public const CHANNEL_TYPES = ['whatsapp', 'messenger', 'instagram'];

    /** The "object" Meta puts at the top of each webhook body, per channel type. */
    private const WEBHOOK_OBJECTS = [
        'whatsapp' => 'whatsapp_business_account',
        'messenger' => 'page',
        'instagram' => 'instagram',
    ];

    public function show(string $type): Response
    {
        $this->authorizeAction($type, 'view');

        $saved = MetaSetting::current();

        return Inertia::render('integrations/Channel', [
            'type' => $type,
            'callbackUrl' => route('webhooks.meta.receive'),
            // The verify token has to be copied into Meta's dashboard, so it is shown; secrets never are.
            'verifyToken' => MetaSetting::verifyToken(),
            'appSecretSource' => filled($saved->app_secret) ? 'database' : (MetaSetting::appSecret() !== null ? 'env' : null),
            'channels' => MetaChannel::where('type', $type)->orderBy('id')->get()
                ->map(fn (MetaChannel $c) => $c->toArray() + ['has_access_token' => filled($c->access_token)]),
            // Events with no "object" (verification, bad signature) belong to the shared webhook, so every page shows them.
            // shortcut: last 50 events only, add pagination when the log is used for real auditing.
            'events' => WebhookEvent::where(fn ($q) => $q
                ->where('payload->object', self::WEBHOOK_OBJECTS[$type])
                ->orWhereNull('payload->object'))
                ->latest('id')->limit(50)->get(),
        ]);
    }

    public function update(Request $request, string $type): RedirectResponse
    {
        // The connection is shared by the three channels; editing it from a channel needs edit on that channel.
        $this->authorizeAction($type, 'edit');

        $data = $request->validate([
            'verify_token' => ['required', 'string', 'min:8', 'max:255'],
            'app_secret' => ['nullable', 'string', 'max:255'],
        ]);

        $settings = MetaSetting::current();
        $settings->verify_token = $data['verify_token'];

        // Empty field keeps the current secret, so it never has to be sent back to the browser.
        if (filled($data['app_secret'] ?? null)) {
            $settings->app_secret = $data['app_secret'];
        }

        $settings->save();

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Credenciales de Meta guardadas.']);

        // Shared by the three channel pages: go back to whichever one saved it.
        return to_route('integrations.show', $type);
    }

    public function storeChannel(Request $request): RedirectResponse
    {
        $type = $request->validate(['type' => ['required', Rule::in(self::CHANNEL_TYPES)]])['type'];
        $this->authorizeAction($type, 'create');

        $data = ['type' => $type] + $request->validate($this->channelRules($type));

        MetaChannel::create($this->withoutBlankToken($data));

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Canal agregado.']);

        return to_route('integrations.show', $data['type']);
    }

    public function updateChannel(Request $request, MetaChannel $channel): RedirectResponse
    {
        $this->authorizeAction($channel->type, 'edit');

        $channel->update($this->withoutBlankToken($request->validate($this->channelRules($channel->type, $channel))));

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Canal actualizado.']);

        return to_route('integrations.show', $channel->type);
    }

    public function destroyChannel(MetaChannel $channel): RedirectResponse
    {
        $this->authorizeAction($channel->type, 'delete');

        $channel->delete();

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Canal eliminado.']);

        return to_route('integrations.show', $channel->type);
    }

    /** Permissions are per channel ("whatsapp.edit"), so they cannot be a fixed route middleware. */
    private function authorizeAction(string $type, string $action): void
    {
        abort_unless(request()->user()->can("{$type}.{$action}"), 403);
    }

    /** @return array<string, mixed> */
    private function channelRules(string $type, ?MetaChannel $ignore = null): array
    {
        return [
            'external_id' => [
                'required', 'string', 'max:255',
                Rule::unique('meta_channels')->where('type', $type)->ignore($ignore),
            ],
            'name' => ['nullable', 'string', 'max:255'],
            'display_name' => ['nullable', 'string', 'max:255'],
            'phone_number' => ['nullable', 'string', 'max:32'],
            'waba_id' => ['nullable', 'string', 'max:255'],
            'facebook_page_id' => ['nullable', 'string', 'max:255'],
            'access_token' => ['nullable', 'string', 'max:4096'],
        ];
    }

    /**
     * Blank token field = keep the saved one (it is never sent to the browser to be re-submitted).
     *
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    private function withoutBlankToken(array $data): array
    {
        if (blank($data['access_token'] ?? null)) {
            unset($data['access_token']);
        }

        return $data;
    }
}
