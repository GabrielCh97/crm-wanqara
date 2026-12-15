<?php

namespace Tests\Feature;

use App\Jobs\ProcessWebhook;
use App\Models\Channel;
use App\Models\ChannelEvent;
use App\Models\ProviderSetting;
use App\Models\User;
use App\Models\WebhookEvent;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Illuminate\Testing\TestResponse;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class TikTokWebhookTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        config(['services.tiktok.app_secret' => 'tt-secret']);
    }

    /** @param array<mixed> $payload */
    private function postSigned(array $payload, ?int $timestamp = null, string $secret = 'tt-secret'): TestResponse
    {
        $body = json_encode($payload);
        $timestamp ??= time();
        $signature = hash_hmac('sha256', $timestamp.'.'.$body, $secret);

        return $this->call('POST', '/api/webhooks/tiktok', [], [], [], [
            'CONTENT_TYPE' => 'application/json',
            'HTTP_TIKTOK_SIGNATURE' => "t={$timestamp},s={$signature}",
        ], $body);
    }

    /** @return array<mixed> */
    private function message(string $messageId = 'msg-1'): array
    {
        return [
            'client_key' => 'ck',
            'event' => 'im_receive_msg',
            'create_time' => 1765700000,
            'user_openid' => 'biz-1',
            'content' => json_encode([
                'from_user' => ['id' => 'user-1', 'role' => 'personal_account'],
                'to_user' => ['id' => 'biz-1', 'role' => 'business_account'],
                'conversation_id' => 'conv-1',
                'message_id' => $messageId,
                'type' => 'text',
                'text' => ['body' => 'hola'],
            ]),
        ];
    }

    public function test_valid_signature_is_stored_and_queued(): void
    {
        Queue::fake();

        $this->postSigned($this->message())->assertOk();

        Queue::assertPushedOn('webhooks', ProcessWebhook::class);
        $this->assertDatabaseHas('webhook_events', ['provider' => 'tiktok', 'event_type' => WebhookEvent::INCOMING]);
    }

    public function test_invalid_old_or_unconfigured_signatures_are_rejected(): void
    {
        Queue::fake();

        $this->postSigned($this->message(), secret: 'wrong')->assertUnauthorized();
        $this->postSigned($this->message(), timestamp: time() - 600)->assertUnauthorized();
        $this->call('POST', '/api/webhooks/tiktok', [], [], [], ['CONTENT_TYPE' => 'application/json'], '{}')->assertUnauthorized();

        config(['services.tiktok.app_secret' => null]);
        $this->postSigned($this->message())->assertUnauthorized();

        Queue::assertNothingPushed();
        $this->assertSame(4, WebhookEvent::where('provider', 'tiktok')->where('event_type', WebhookEvent::BAD_SIGNATURE)->count());
    }

    public function test_messages_are_deduplicated_and_other_events_ignored(): void
    {
        $this->postSigned($this->message('msg-1'))->assertOk();
        $this->postSigned($this->message('msg-1'))->assertOk();
        $this->postSigned($this->message('msg-2'))->assertOk();
        $this->postSigned(['event' => 'im_send_msg', 'user_openid' => 'biz-1', 'content' => '{}'])->assertOk();
        $this->postSigned(['event' => 'im_receive_msg_eu', 'user_openid' => 'biz-1', 'content' => '{"timestamp":1}'])->assertOk();

        $this->assertSame(3, ChannelEvent::where('channel', 'tiktok')->count());
        $this->assertSame('user-1', ChannelEvent::where('external_id', 'msg-1')->value('sender_id'));
        $this->assertSame('biz-1', ChannelEvent::where('external_id', 'msg-1')->value('account_id'));
        $this->assertTrue(Channel::where('type', 'tiktok')->where('external_id', 'biz-1')->exists());
        $this->assertSame(0, WebhookEvent::where('provider', 'tiktok')->where('processed', false)->count());
    }

    public function test_referrals_from_ads_and_links_are_stored(): void
    {
        $referral = fn (array $r) => ['event' => 'im_referral_msg', 'user_openid' => 'biz-1', 'content' => json_encode([
            'from_user' => ['id' => 'user-1', 'role' => 'personal_account'],
            'conversation_id' => 'conv-1',
            'referral' => $r,
        ])];

        $this->postSigned($referral(['source' => 'ad', 'ad' => ['advertiser_id' => 'adv-1', 'ad_id' => 'ad-1']]))->assertOk();
        $this->postSigned($referral(['source' => 'short_link', 'short_link' => ['ref' => 'bio']]))->assertOk();

        $this->assertSame(
            [['ad', 'ad-1', null], ['short_link', null, 'bio']],
            ChannelEvent::where('kind', 'referral')->orderBy('source')->get()
                ->map(fn ($e) => [$e->source, $e->ad_id, $e->ref])->all(),
        );
    }

    public function test_tiktok_has_no_get_handshake(): void
    {
        $this->get('/api/webhooks/tiktok')->assertNotFound();
        $this->get('/api/webhooks/telegram')->assertNotFound();
    }

    public function test_tiktok_page_uses_its_own_credentials_and_permissions(): void
    {
        $this->seed(RolesAndPermissionsSeeder::class);
        $admin = User::factory()->create()->assignRole('admin');
        $agent = User::factory()->create()->assignRole('agente');
        ProviderSetting::create(['provider' => 'meta', 'verify_token' => 'meta-token', 'app_secret' => 'meta-secret']);

        $this->actingAs($agent)->get(route('integrations.show', 'tiktok'))->assertForbidden();

        $this->actingAs($admin)
            ->get(route('integrations.show', 'tiktok'))
            ->assertOk()
            ->assertDontSee('meta-token')
            ->assertInertia(fn (Assert $page) => $page
                ->where('provider.key', 'tiktok')
                ->where('callbackUrl', route('webhooks.receive', 'tiktok'))
                ->where('verifyToken', null)
                ->where('appSecretSource', 'env'));

        $this->actingAs($admin)
            ->put(route('integrations.credentials.update', 'tiktok'), ['app_secret' => 'saved-tt-secret'])
            ->assertRedirect(route('integrations.show', 'tiktok'));

        $this->assertSame('saved-tt-secret', ProviderSetting::for('tiktok')->appSecret());
        $this->assertSame('meta-secret', ProviderSetting::for('meta')->appSecret());

        $this->actingAs($admin)->post(route('integrations.channels.store'), ['type' => 'tiktok', 'external_id' => 'biz-1'])
            ->assertRedirect(route('integrations.show', 'tiktok'));
        $this->assertTrue(Channel::where('type', 'tiktok')->where('external_id', 'biz-1')->exists());
    }
}
