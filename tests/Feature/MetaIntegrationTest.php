<?php

namespace Tests\Feature;

use App\Models\Channel;
use App\Models\ProviderSetting;
use App\Models\User;
use App\Models\WebhookEvent;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class MetaIntegrationTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolesAndPermissionsSeeder::class);
    }

    private function admin(): User
    {
        return User::factory()->create()->assignRole('admin');
    }

    public function test_guests_are_sent_to_login(): void
    {
        $this->get(route('integrations.show', 'whatsapp'))->assertRedirect(route('login'));
        $this->put(route('integrations.credentials.update', 'whatsapp'), ['verify_token' => 'token-12345'])->assertRedirect(route('login'));
    }

    public function test_users_without_the_permission_are_forbidden(): void
    {
        $agent = User::factory()->create()->assignRole('agente');

        $this->actingAs($agent)->get(route('integrations.show', 'whatsapp'))->assertForbidden();
        $this->actingAs($agent)->post(route('integrations.channels.store'), ['type' => 'whatsapp', 'external_id' => '1'])->assertForbidden();
    }

    public function test_page_shows_callback_url_and_never_the_app_secret(): void
    {
        ProviderSetting::create(['provider' => 'meta', 'verify_token' => 'my-verify-token', 'app_secret' => 'super-secret']);

        $this->actingAs($this->admin())
            ->get(route('integrations.show', 'messenger'))
            ->assertOk()
            ->assertDontSee('super-secret')
            ->assertInertia(fn (Assert $page) => $page
                ->component('integrations/Channel')
                ->where('type', 'messenger')
                ->where('callbackUrl', route('webhooks.receive', 'meta'))
                ->where('verifyToken', 'my-verify-token')
                ->where('appSecretSource', 'database'));
    }

    public function test_saving_encrypts_credentials_and_blank_secret_keeps_the_old_one(): void
    {
        $user = $this->admin();

        $this->actingAs($user)
            ->from(route('integrations.show', 'instagram'))
            ->put(route('integrations.credentials.update', 'instagram'), ['verify_token' => 'token-12345', 'app_secret' => 'first-secret'])
            ->assertRedirect(route('integrations.show', 'instagram'));

        $this->assertNotSame('first-secret', DB::table('provider_settings')->value('app_secret'));

        $this->actingAs($user)->put(route('integrations.credentials.update', 'instagram'), ['verify_token' => 'token-67890', 'app_secret' => '']);

        $this->assertSame('token-67890', ProviderSetting::for('meta')->verifyToken());
        $this->assertSame('first-secret', ProviderSetting::for('meta')->appSecret());
    }

    public function test_webhook_uses_the_saved_verify_token(): void
    {
        ProviderSetting::create(['provider' => 'meta', 'verify_token' => 'saved-token']);

        $this->get('/api/webhooks/meta?hub.mode=subscribe&hub.verify_token=saved-token&hub.challenge=42')
            ->assertOk()
            ->assertSee('42');
    }

    public function test_whatsapp_channel_can_be_added_and_its_token_is_encrypted_and_hidden(): void
    {
        $this->actingAs($this->admin());

        $this->post(route('integrations.channels.store'), [
            'type' => 'whatsapp',
            'name' => 'Mi número principal',
            'phone_number' => '+34600000000',
            'external_id' => '111',
            'access_token' => 'EAAG-secret-token',
            'waba_id' => '999',
        ])->assertRedirect(route('integrations.show', 'whatsapp'));

        $channel = Channel::firstOrFail();
        $this->assertSame('EAAG-secret-token', $channel->access_token);
        $this->assertNotSame('EAAG-secret-token', DB::table('channels')->value('access_token'));

        $this->get(route('integrations.show', 'whatsapp'))
            ->assertDontSee('EAAG-secret-token')
            ->assertInertia(fn (Assert $page) => $page
                ->where('channels.0.has_access_token', true)
                ->where('channels.0.waba_id', '999')
                ->missing('channels.0.access_token'));
    }

    public function test_duplicate_channel_is_rejected(): void
    {
        Channel::create(['type' => 'messenger', 'external_id' => '222']);

        $this->actingAs($this->admin())
            ->post(route('integrations.channels.store'), ['type' => 'messenger', 'external_id' => '222'])
            ->assertSessionHasErrors('external_id');
    }

    public function test_channel_update_keeps_token_when_blank_and_channel_can_be_deleted(): void
    {
        $this->actingAs($this->admin());
        $channel = Channel::create(['type' => 'instagram', 'external_id' => '333', 'access_token' => 'old-token']);

        $this->patch(route('integrations.channels.update', $channel), [
            'external_id' => '333',
            'name' => 'Ventas',
            'access_token' => '',
        ])->assertRedirect(route('integrations.show', 'instagram'));

        $this->assertSame('Ventas', $channel->fresh()->name);
        $this->assertSame('old-token', $channel->fresh()->access_token);

        $this->delete(route('integrations.channels.destroy', $channel))->assertRedirect(route('integrations.show', 'instagram'));
        $this->assertModelMissing($channel);
    }

    public function test_each_channel_page_lists_only_its_own_channels_and_events(): void
    {
        Channel::create(['type' => 'whatsapp', 'external_id' => '1']);
        Channel::create(['type' => 'instagram', 'external_id' => '2']);
        WebhookEvent::create(['event_type' => 'webhook_incoming', 'provider' => 'meta', 'success' => true, 'payload' => ['object' => 'instagram']]);
        WebhookEvent::create(['event_type' => 'webhook_incoming', 'provider' => 'meta', 'success' => true, 'payload' => ['object' => 'whatsapp_business_account']]);
        WebhookEvent::create(['event_type' => 'webhook_bad_signature', 'provider' => 'meta', 'success' => false, 'payload' => null]);

        $this->actingAs($this->admin())
            ->get(route('integrations.show', 'instagram'))
            ->assertInertia(fn (Assert $page) => $page
                ->has('channels', 1)
                ->where('channels.0.external_id', '2')
                // Su propio evento más el compartido sin "object".
                ->has('events', 2));
    }

    public function test_each_action_needs_its_own_permission_on_that_channel(): void
    {
        $role = Role::create(['name' => 'lector'])->givePermissionTo('whatsapp.view', 'whatsapp.edit');
        $user = User::factory()->create()->assignRole($role);
        $channel = Channel::create(['type' => 'whatsapp', 'external_id' => '1']);

        $this->actingAs($user);
        $this->get(route('integrations.show', 'whatsapp'))->assertOk();
        $this->get(route('integrations.show', 'instagram'))->assertForbidden();
        $this->patch(route('integrations.channels.update', $channel), ['external_id' => '1'])->assertRedirect();
        $this->post(route('integrations.channels.store'), ['type' => 'whatsapp', 'external_id' => '2'])->assertForbidden();
        $this->delete(route('integrations.channels.destroy', $channel))->assertForbidden();
        $this->put(route('integrations.credentials.update', 'messenger'), ['verify_token' => 'token-12345'])->assertForbidden();
        $this->assertModelExists($channel);
    }

    public function test_unknown_channel_type_is_not_found(): void
    {
        $this->actingAs($this->admin())->get('/integrations/telegram')->assertNotFound();
    }
}
