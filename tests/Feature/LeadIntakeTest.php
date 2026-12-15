<?php

namespace Tests\Feature;

use App\Models\Channel;
use App\Models\Lead;
use App\Models\Pipeline;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

class LeadIntakeTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        config(['services.meta.app_secret' => 'app-secret']);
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

    /** @return array<mixed> */
    private function whatsapp(string $wamid, string $from = '593991234567'): array
    {
        return ['object' => 'whatsapp_business_account', 'entry' => [['changes' => [['value' => [
            'metadata' => ['phone_number_id' => '111'],
            'contacts' => [['wa_id' => $from, 'profile' => ['name' => 'Ana Pérez']]],
            'messages' => [['id' => $wamid, 'from' => $from, 'type' => 'text', 'text' => ['body' => 'hola']]],
        ]]]]]];
    }

    private function stageOf(Lead $lead): string
    {
        return $lead->stage->pipeline->name.'/'.$lead->stage->name;
    }

    public function test_first_whatsapp_message_creates_an_unassigned_lead_in_the_default_pipeline(): void
    {
        $this->receive($this->whatsapp('wamid.1'));

        $lead = Lead::sole();
        $this->assertSame('Ventas/Nuevo', $this->stageOf($lead));
        $this->assertSame(['Ana Pérez', '+593991234567', null], [$lead->name, $lead->phone, $lead->assigned_to]);
        $this->assertSame(Channel::sole()->id, $lead->channel_id);
    }

    public function test_repeated_and_redelivered_messages_do_not_duplicate_the_lead(): void
    {
        $this->receive($this->whatsapp('wamid.1'));
        $this->receive($this->whatsapp('wamid.1'));
        $this->receive($this->whatsapp('wamid.2'));

        $this->assertSame(1, Lead::count());
    }

    public function test_lead_goes_to_the_pipeline_assigned_to_its_channel(): void
    {
        $support = Pipeline::create(['name' => 'Soporte']);
        $support->stages()->createMany([
            ['name' => 'Ganado', 'type' => 'won', 'position' => 0],
            ['name' => 'Recibido', 'type' => 'open', 'position' => 1],
        ]);
        Channel::create(['type' => 'whatsapp', 'external_id' => '111', 'pipeline_id' => $support->id]);

        $this->receive($this->whatsapp('wamid.1'));

        $this->assertSame('Soporte/Recibido', $this->stageOf(Lead::sole()));
    }

    public function test_a_contact_whose_lead_was_closed_gets_a_new_one(): void
    {
        $this->receive($this->whatsapp('wamid.1'));
        $won = Pipeline::where('is_default', true)->sole()->stages()->where('type', 'won')->sole();
        Lead::sole()->update(['pipeline_stage_id' => $won->id]);

        $this->receive($this->whatsapp('wamid.2'));

        $this->assertSame(2, Lead::count());
    }

    public function test_messenger_message_creates_a_lead_but_statuses_and_comments_do_not(): void
    {
        $this->receive(['object' => 'page', 'entry' => [[
            'id' => '222',
            'messaging' => [['sender' => ['id' => 'psid'], 'message' => ['mid' => 'm_1', 'text' => 'hi']]],
            'changes' => [['field' => 'feed', 'value' => ['item' => 'comment', 'comment_id' => 'c_1', 'from' => ['id' => 'u1']]]],
        ]]]);
        $this->receive(['object' => 'whatsapp_business_account', 'entry' => [['changes' => [['value' => [
            'metadata' => ['phone_number_id' => '111'],
            'statuses' => [['id' => 'wamid.9', 'status' => 'sent', 'recipient_id' => '5930000']],
        ]]]]]]);

        $lead = Lead::sole();
        $this->assertSame(['psid', null], [$lead->sender_id, $lead->name]);
    }
}
