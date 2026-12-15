<?php

namespace App\Events;

use App\Models\Message;
use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcast;
use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

/** Mensaje nuevo o actualizado, al chat de cada lead del contacto. En cola: si Reverb cae, no se pierde el mensaje. */
class MessageChanged implements ShouldBroadcast, ShouldDispatchAfterCommit
{
    use Dispatchable, SerializesModels;

    public function __construct(public Message $message) {}

    public function broadcastAs(): string
    {
        return 'message.changed';
    }

    /** @return list<PrivateChannel> */
    public function broadcastOn(): array
    {
        return $this->message->leads()->pluck('id')
            ->map(fn (int $id) => new PrivateChannel("lead.{$id}"))->all();
    }

    /** @return array<string, mixed> */
    public function broadcastWith(): array
    {
        return ['message' => $this->message->toChat()];
    }
}
