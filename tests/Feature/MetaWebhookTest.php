<?php

namespace Tests\Feature;

use App\Jobs\ProcessMetaWebhook;
use App\Models\MetaChannel;
use App\Models\MetaEvent;
use App\Models\WebhookEvent;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

class MetaWebhookTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        config(['services.meta.verify_token' => 'verify-me', 'services.meta.app_secret' => 'app-secret']);
    }

    /** @param array<mixed> $payload */
    private function postSigned(array $payload, ?string $signature = null): TestResponse
    {
        $body = json_encode($payload);
        $signature ??= 'sha256='.hash_hmac('sha256', $body, 'app-secret');

        return $this->call('POST', '/api/webhooks/meta', [], [], [], [
            'CONTENT_TYPE' => 'application/json',
            'HTTP_X_HUB_SIGNATURE_256' => $signature,
        ], $body);
    }

    /** @return array<mixed> */
    private function whatsappStatus(string $wamid, string $status): array
    {
        return ['object' => 'whatsapp_business_account', 'entry' => [['id' => 'waba', 'changes' => [['field' => 'messages', 'value' => [
            'metadata' => ['phone_number_id' => '111'],
            'statuses' => [['id' => $wamid, 'status' => $status, 'recipient_id' => '5215550000']],
        ]]]]]];
    }

    public function test_verification_returns_challenge_and_marks_channels_verified(): void
    {
        $channel = MetaChannel::create(['type' => 'whatsapp', 'external_id' => '111']);

        $this->get('/api/webhooks/meta?hub.mode=subscribe&hub.verify_token=verify-me&hub.challenge=12345')
            ->assertOk()
            ->assertSee('12345');

        $this->assertTrue($channel->fresh()->webhook_verified);
        $this->assertDatabaseHas('webhook_events', ['event_type' => WebhookEvent::VERIFICATION]);
        $this->assertStringNotContainsString('verify-me', (string) json_encode(WebhookEvent::first()->payload));
    }

    public function test_verification_with_wrong_token_is_forbidden(): void
    {
        $this->get('/api/webhooks/meta?hub.mode=subscribe&hub.verify_token=nope&hub.challenge=1')->assertForbidden();

        $this->assertDatabaseHas('webhook_events', ['event_type' => WebhookEvent::VERIFICATION_FAILED, 'response_status' => 403]);
    }

    public function test_bad_signature_is_rejected_and_not_processed(): void
    {
        Queue::fake();

        $this->postSigned($this->whatsappStatus('wamid.1', 'sent'), 'sha256=bad')->assertUnauthorized();

        Queue::assertNothingPushed();
        $this->assertDatabaseHas('webhook_events', ['event_type' => WebhookEvent::BAD_SIGNATURE, 'response_status' => 401]);
    }

    public function test_valid_post_is_stored_and_queued_on_webhooks_queue(): void
    {
        Queue::fake();

        $this->postSigned($this->whatsappStatus('wamid.1', 'sent'))->assertOk()->assertSee('EVENT_RECEIVED');

        Queue::assertPushedOn('webhooks', ProcessMetaWebhook::class);
        $this->assertDatabaseHas('webhook_events', ['event_type' => WebhookEvent::INCOMING, 'processed' => false]);
    }

    public function test_messages_and_comments_from_all_channels_are_deduplicated(): void
    {
        $whatsapp = ['object' => 'whatsapp_business_account', 'entry' => [['changes' => [['value' => [
            'metadata' => ['phone_number_id' => '111'],
            'messages' => [['id' => 'wamid.A', 'from' => '5215550000', 'type' => 'text', 'text' => ['body' => 'hola']]],
        ]]]]]];
        $page = ['object' => 'page', 'entry' => [[
            'id' => '222',
            'messaging' => [['sender' => ['id' => 'psid'], 'message' => ['mid' => 'm_1', 'text' => 'hi']]],
            'changes' => [['field' => 'feed', 'value' => ['item' => 'comment', 'comment_id' => 'c_1', 'from' => ['id' => 'u1']]]],
        ]]];
        $instagram = ['object' => 'instagram', 'entry' => [[
            'id' => '333',
            'messaging' => [['sender' => ['id' => 'igsid'], 'message' => ['mid' => 'ig_m_1']]],
            'changes' => [
                ['field' => 'comments', 'value' => ['id' => 'ig_c_1', 'from' => ['id' => 'u2']]],
                ['field' => 'comments', 'value' => ['comment_id' => 'ig_c_2', 'from' => ['id' => 'u3']]],
            ],
        ]]];

        foreach ([$whatsapp, $page, $instagram, $whatsapp, $page, $instagram] as $payload) {
            $this->postSigned($payload)->assertOk();
        }

        $this->assertSame(
            ['comment:c_1', 'comment:ig_c_1', 'comment:ig_c_2', 'message:ig_m_1', 'message:m_1', 'message:wamid.A'],
            MetaEvent::all()->map(fn ($e) => "$e->kind:$e->external_id")->sort()->values()->all(),
        );
        $this->assertSame(3, MetaChannel::count());
        $this->assertSame(0, WebhookEvent::where('event_type', WebhookEvent::INCOMING)->where('processed', false)->count());
    }

    public function test_statuses_only_move_forward_but_failed_always_applies(): void
    {
        $this->postSigned($this->whatsappStatus('wamid.S', 'read'));
        $this->postSigned($this->whatsappStatus('wamid.S', 'delivered'));
        $this->assertSame('read', MetaEvent::where('external_id', 'wamid.S')->value('status'));

        $this->postSigned($this->whatsappStatus('wamid.S', 'failed'));
        $this->assertSame('failed', MetaEvent::where('external_id', 'wamid.S')->value('status'));

        $this->postSigned($this->whatsappStatus('wamid.T', 'sent'));
        $this->postSigned($this->whatsappStatus('wamid.T', 'delivered'));
        $this->assertSame('delivered', MetaEvent::where('external_id', 'wamid.T')->value('status'));
    }
}
