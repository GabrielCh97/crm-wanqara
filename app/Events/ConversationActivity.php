<?php

namespace App\Events;

use App\Models\Message;
use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcast;
use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

/** Aviso a la bandeja de cada pipeline: sin contenido, porque ahí escuchan agentes que no ven todos los leads. */
class ConversationActivity implements ShouldBroadcast, ShouldDispatchAfterCommit
{
    use Dispatchable, SerializesModels;

    public function __construct(public Message $message) {}

    public function broadcastAs(): string
    {
        return 'conversation.activity';
    }

    /** @return list<PrivateChannel> */
    public function broadcastOn(): array
    {
        return $this->message->leads()->join('pipeline_stages', 'pipeline_stages.id', '=', 'leads.pipeline_stage_id')
            ->distinct()->pluck('pipeline_stages.pipeline_id')
            ->map(fn (int $id) => new PrivateChannel("pipeline.{$id}"))->all();
    }

    /** @return array<string, int> */
    public function broadcastWith(): array
    {
        return ['message_id' => $this->message->id];
    }
}
