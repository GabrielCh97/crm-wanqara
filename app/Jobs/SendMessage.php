<?php

namespace App\Jobs;

use App\Messaging\ProviderRegistry;
use App\Models\Message;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Http\Client\RequestException;
use Throwable;

/** Envía un mensaje saliente. Sin reintentos: repetir podría duplicarlo al cliente; el error queda visible en el chat. */
class SendMessage implements ShouldQueue
{
    use Queueable;

    public int $tries = 1;

    public function __construct(public int $messageId) {}

    public function handle(): void
    {
        $message = Message::with('channel')->find($this->messageId);

        if (! $message || $message->status !== 'pending') {
            return;
        }

        try {
            $id = ProviderRegistry::get(ProviderRegistry::keyForChannel($message->channel->type))->send($message->channel, $message);
            $message->update(['external_id' => $id, 'status' => 'sent', 'error' => null]);
        } catch (Throwable $e) {
            // Meta explica el motivo en error.message (p. ej. fuera de la ventana de 24 h).
            $reason = $e instanceof RequestException ? ($e->response->json('error.message') ?? $e->getMessage()) : $e->getMessage();
            $message->update(['status' => 'failed', 'error' => mb_substr($reason, 0, 1000)]);
        }
    }
}
