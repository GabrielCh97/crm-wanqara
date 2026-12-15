<?php

namespace App\Http\Controllers\Integrations;

use App\Http\Controllers\Controller;
use App\Messaging\ProviderRegistry;
use App\Models\Channel;
use App\Models\ProviderSetting;
use App\Models\WebhookEvent;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

class IntegrationController extends Controller
{
    public function show(string $type): Response
    {
        $this->authorizeAction($type, 'view');

        $key = ProviderRegistry::keyForChannel($type);
        $provider = ProviderRegistry::get($key);
        $settings = ProviderSetting::for($key);
        $usesVerifyToken = array_key_exists('verify_token', $provider->credentialRules());

        return Inertia::render('integrations/Channel', [
            'type' => $type,
            'provider' => ['key' => $key, 'label' => $provider->label(), 'channels' => $provider->channels()],
            'callbackUrl' => route('webhooks.receive', $key),
            // El verify token se copia en el panel de Meta; los secretos nunca se envían.
            'verifyToken' => $usesVerifyToken ? $settings->verifyToken() ?? '' : null,
            'appSecretSource' => $settings->appSecretSource(),
            'channels' => Channel::where('type', $type)->orderBy('id')->get()
                ->map(fn (Channel $c) => $c->toArray() + ['has_access_token' => filled($c->access_token)]),
            // shortcut: solo los últimos 50; paginar si se usa para auditoría.
            'events' => WebhookEvent::where('provider', $key)
                ->tap(fn ($query) => $provider->scopeEvents($query, $type))
                ->latest('id')->limit(50)->get(),
        ]);
    }

    public function update(Request $request, string $type): RedirectResponse
    {
        // Las credenciales son del proveedor; editarlas pide permiso de edición en este canal.
        $this->authorizeAction($type, 'edit');

        $key = ProviderRegistry::keyForChannel($type);
        $provider = ProviderRegistry::get($key);
        $data = $request->validate($provider->credentialRules());

        $settings = ProviderSetting::for($key);

        if (array_key_exists('verify_token', $data)) {
            $settings->verify_token = $data['verify_token'];
        }

        // Vacío conserva el secreto actual, que nunca se devuelve al navegador.
        if (filled($data['app_secret'] ?? null)) {
            $settings->app_secret = $data['app_secret'];
        }

        $settings->save();

        Inertia::flash('toast', ['type' => 'success', 'message' => "Credenciales de {$provider->label()} guardadas."]);

        return to_route('integrations.show', $type);
    }

    public function storeChannel(Request $request): RedirectResponse
    {
        $type = $request->validate(['type' => ['required', Rule::in(ProviderRegistry::channelTypes())]])['type'];
        $this->authorizeAction($type, 'create');

        $data = ['type' => $type] + $request->validate($this->channelRules($type));

        Channel::create($this->withoutBlankToken($data));

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Canal agregado.']);

        return to_route('integrations.show', $type);
    }

    public function updateChannel(Request $request, Channel $channel): RedirectResponse
    {
        $this->authorizeAction($channel->type, 'edit');

        $channel->update($this->withoutBlankToken($request->validate($this->channelRules($channel->type, $channel))));

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Canal actualizado.']);

        return to_route('integrations.show', $channel->type);
    }

    public function destroyChannel(Channel $channel): RedirectResponse
    {
        $this->authorizeAction($channel->type, 'delete');

        $channel->delete();

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Canal eliminado.']);

        return to_route('integrations.show', $channel->type);
    }

    /** Los permisos son por canal ("whatsapp.edit"), no caben en un middleware fijo. */
    private function authorizeAction(string $type, string $action): void
    {
        abort_unless(request()->user()->can("{$type}.{$action}"), 403);
    }

    /** @return array<string, mixed> */
    private function channelRules(string $type, ?Channel $ignore = null): array
    {
        return [
            'external_id' => [
                'required', 'string', 'max:255',
                Rule::unique('channels')->where('type', $type)->ignore($ignore),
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
     * Token vacío = conservar el guardado.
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
