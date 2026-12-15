<?php

namespace Tests\Feature;

use App\Models\Channel;
use App\Models\Lead;
use App\Models\Message;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\URL;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

class ChatTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolesAndPermissionsSeeder::class);
        config(['services.meta.app_secret' => 'app-secret']);
        Storage::fake();
        $this->admin = User::factory()->create()->assignRole('admin');
    }

    /** @param array<mixed> $payload */
    private function receive(array $payload): TestResponse
    {
        $body = json_encode($payload);

        return $this->call('POST', '/api/webhooks/meta', [], [], [], [
            'CONTENT_TYPE' => 'application/json',
            'HTTP_X_HUB_SIGNATURE_256' => 'sha256='.hash_hmac('sha256', $body, 'app-secret'),
        ], $body)->assertOk();
    }

    /**
     * @param  array<mixed>  $message
     * @return array<mixed>
     */
    private function whatsapp(array $message): array
    {
        return ['object' => 'whatsapp_business_account', 'entry' => [['changes' => [['value' => [
            'metadata' => ['phone_number_id' => '111'],
            'contacts' => [['wa_id' => '593991234567', 'profile' => ['name' => 'Ana']]],
            'messages' => [['from' => '593991234567', ...$message]],
        ]]]]]];
    }

    /** Lead de WhatsApp con su canal listo para responder. */
    private function lead(): Lead
    {
        $this->receive($this->whatsapp(['id' => 'wamid.in', 'type' => 'text', 'text' => ['body' => 'hola']]));
        Channel::sole()->update(['access_token' => 'token']);

        return Lead::sole();
    }

    public function test_inbound_text_and_media_are_stored_and_media_is_downloaded(): void
    {
        Http::fake([
            'graph.facebook.com/*/media-1' => Http::response(['url' => 'https://lookaside.test/f', 'mime_type' => 'image/jpeg']),
            'lookaside.test/*' => Http::response('jpeg-bytes'),
        ]);
        $this->lead();

        $this->receive($this->whatsapp(['id' => 'wamid.2', 'type' => 'image', 'image' => ['id' => 'media-1', 'mime_type' => 'image/jpeg', 'caption' => 'foto']]));

        [$text, $image] = Message::orderBy('id')->get();
        $this->assertSame(['in', 'text', 'hola'], [$text->direction, $text->type, $text->body]);
        $this->assertSame(['image', 'foto', 'image/jpeg', '593991234567'], [$image->type, $image->body, $image->media_mime, $image->contact_id]);
        $this->assertSame('jpeg-bytes', Storage::get($image->media_path));
    }

    public function test_reply_is_sent_and_statuses_only_move_forward(): void
    {
        $lead = $this->lead();
        Http::fake(['graph.facebook.com/*/111/messages' => Http::response(['messages' => [['id' => 'wamid.out']]])]);

        $this->actingAs($this->admin)->post(route('chat.messages.store', $lead), ['body' => 'Hola Ana'])->assertRedirect();

        $sent = Message::where('direction', 'out')->sole();
        $this->assertSame(['sent', 'wamid.out', $this->admin->id], [$sent->status, $sent->external_id, $sent->user_id]);
        Http::assertSent(fn ($r) => $r['to'] === '593991234567' && $r['text']['body'] === 'Hola Ana');

        $status = fn (string $s) => $this->receive(['object' => 'whatsapp_business_account', 'entry' => [['changes' => [['value' => [
            'metadata' => ['phone_number_id' => '111'],
            'statuses' => [['id' => 'wamid.out', 'status' => $s, 'recipient_id' => '593991234567']],
        ]]]]]]);
        $status('read');
        $status('delivered');

        $this->assertSame('read', $sent->fresh()->status);
    }

    public function test_failed_send_keeps_the_meta_error(): void
    {
        $lead = $this->lead();
        Http::fake(['graph.facebook.com/*' => Http::response(['error' => ['message' => 'Fuera de la ventana de 24 horas']], 400)]);

        $this->actingAs($this->admin)->post(route('chat.messages.store', $lead), ['body' => 'Hola']);

        $m = Message::where('direction', 'out')->sole();
        $this->assertSame(['failed', 'Fuera de la ventana de 24 horas'], [$m->status, $m->error]);
    }

    public function test_file_is_uploaded_to_whatsapp_then_sent_by_id(): void
    {
        $lead = $this->lead();
        Http::fake([
            'graph.facebook.com/*/111/media' => Http::response(['id' => 'up-1']),
            'graph.facebook.com/*/111/messages' => Http::response(['messages' => [['id' => 'wamid.doc']]]),
        ]);

        $this->actingAs($this->admin)->post(route('chat.messages.store', $lead), [
            'file' => UploadedFile::fake()->create('cotizacion.pdf', 20, 'application/pdf'),
        ]);

        $m = Message::where('direction', 'out')->sole();
        $this->assertSame(['document', 'sent', 'cotizacion.pdf'], [$m->type, $m->status, $m->media_name]);
        Http::assertSent(fn ($r) => str_ends_with($r->url(), '/messages') && $r['document']['id'] === 'up-1');
    }

    public function test_message_needs_text_or_file_and_strangers_cannot_read_or_reply(): void
    {
        $lead = $this->lead();

        $this->actingAs($this->admin)->post(route('chat.messages.store', $lead), ['body' => ''])
            ->assertSessionHasErrors('body');

        $stranger = User::factory()->create();
        $this->actingAs($stranger)->get(route('chat.show', $lead))->assertForbidden();
        $this->actingAs($stranger)->post(route('chat.messages.store', $lead), ['body' => 'x'])->assertForbidden();
        $this->assertSame(0, Message::where('direction', 'out')->count());
    }

    public function test_media_is_private_and_unsafe_files_are_downloaded_not_rendered(): void
    {
        $lead = $this->lead();
        Storage::put('messages/x.html', '<script>alert(1)</script>');
        Storage::put('messages/x.jpg', 'jpeg');
        $base = ['channel_id' => $lead->channel_id, 'contact_id' => $lead->sender_id, 'direction' => 'in', 'status' => 'sent'];
        $html = Message::create($base + ['type' => 'document', 'media_path' => 'messages/x.html', 'media_mime' => 'text/html', 'media_name' => 'x.html']);
        $jpg = Message::create($base + ['type' => 'image', 'media_path' => 'messages/x.jpg', 'media_mime' => 'image/jpeg']);

        // Tiene leads.view pero no ve este pipeline.
        $this->actingAs(User::factory()->create()->givePermissionTo('leads.view'))
            ->get(route('messages.media', $jpg))->assertNotFound();

        $this->actingAs($this->admin);
        $this->get(route('messages.media', $jpg))->assertOk()->assertHeader('Content-Type', 'image/jpeg');
        $res = $this->get(route('messages.media', $html))->assertOk()->assertHeader('Content-Type', 'application/octet-stream');
        $this->assertStringStartsWith('attachment', (string) $res->headers->get('Content-Disposition'));
    }

    public function test_public_media_link_needs_a_signature_and_only_serves_outgoing_files(): void
    {
        $lead = $this->lead();
        Storage::put('messages/o.jpg', 'jpeg');
        $base = ['channel_id' => $lead->channel_id, 'contact_id' => $lead->sender_id, 'status' => 'sent', 'type' => 'image', 'media_path' => 'messages/o.jpg', 'media_mime' => 'image/jpeg'];
        $out = Message::create($base + ['direction' => 'out']);
        $in = Message::create($base + ['direction' => 'in']);

        $this->get($out->publicMediaUrl())->assertOk();
        $this->get(route('messages.media.public', $out))->assertForbidden();
        $this->get(URL::temporarySignedRoute('messages.media.public', now()->addHour(), $in))->assertNotFound();
    }

    public function test_messenger_echo_sent_from_the_meta_inbox_is_stored_once(): void
    {
        $this->receive(['object' => 'page', 'entry' => [[
            'id' => '222',
            'messaging' => [['sender' => ['id' => 'psid'], 'message' => ['mid' => 'm_1', 'text' => 'hola']]],
        ]]]);
        $echo = fn () => $this->receive(['object' => 'page', 'entry' => [[
            'id' => '222',
            'messaging' => [['sender' => ['id' => '222'], 'recipient' => ['id' => 'psid'], 'message' => ['mid' => 'm_echo', 'is_echo' => true, 'text' => 'Te escribo desde Meta']]],
        ]]]);

        $echo();
        $echo();

        $out = Message::where('direction', 'out')->sole();
        $this->assertSame(['psid', 'Te escribo desde Meta'], [$out->contact_id, $out->body]);
        $this->assertSame(1, Lead::count());
    }

    public function test_chat_page_shows_the_conversation_and_its_messages(): void
    {
        $lead = $this->lead();

        $this->actingAs($this->admin)->get(route('chat.show', $lead))
            ->assertInertia(fn ($page) => $page->component('chat/Index')
                ->where('lead.id', $lead->id)
                ->where('lead.can_reply', true)
                ->where('messages.0.body', 'hola')
                ->where('conversations.0.last.body', 'hola'));
    }
}
