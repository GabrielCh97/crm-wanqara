<?php

namespace App\Jobs;

use App\Messaging\ProviderRegistry;
use App\Models\Channel;
use App\Models\ChannelEvent;
use App\Models\WebhookEvent;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Log;
use Throwable;

/** Convierte un webhook crudo en filas de channel_events. Se puede reintentar: todo es idempotente. */
class ProcessWebhook implements ShouldQueue
{
    use Queueable;

    public int $tries = 5;

    /** @var list<int> */
    public array $backoff = [10, 60, 300, 900];

    /** Los estados solo avanzan; "failed" siempre se aplica. */
    private const STATUS_RANK = ['sent' => 1, 'delivered' => 2, 'read' => 3, 'played' => 4];

    public function __construct(public int $webhookEventId)
    {
        $this->onQueue('webhooks');
    }

    public function handle(): void
    {
        $event = WebhookEvent::find($this->webhookEventId);

        if (! $event || $event->processed) {
            return;
        }

        $items = ProviderRegistry::get($event->provider ?? 'meta')->extract($event->payload ?? []);

        foreach (collect($items)->unique(fn ($i) => $i['channel'].'|'.$i['account_id']) as $item) {
            if ($item['account_id'] !== null) {
                // Un evento firmado de la cuenta prueba que la suscripción funciona.
                Channel::firstOrCreate(
                    ['type' => $item['channel'], 'external_id' => $item['account_id']],
                    ['webhook_verified' => true],
                );
            }
        }

        foreach ($items as $item) {
            $this->store($item);
        }

        $event->update(['processed' => true]);
    }

    public function failed(?Throwable $e): void
    {
        $message = $e?->getMessage() ?? 'Unknown error';
        $provider = WebhookEvent::whereKey($this->webhookEventId)->value('provider');

        WebhookEvent::whereKey($this->webhookEventId)->update(['error_message' => $message]);
        WebhookEvent::create([
            'event_type' => WebhookEvent::PROCESSING_ERROR,
            'provider' => $provider,
            'success' => false,
            'error_message' => $message,
            'payload' => ['webhook_event_id' => $this->webhookEventId],
        ]);
        Log::error('Webhook processing failed', ['webhook_event_id' => $this->webhookEventId, 'error' => $message]);
    }

    /**
     * @param  array{channel: string, kind: string, external_id: string, account_id: ?string, sender_id: ?string, status: ?string, source: ?string, ad_id: ?string, ref: ?string, ctwa_clid: ?string, payload: array<mixed>}  $item
     */
    private function store(array $item): void
    {
        $now = now();
        $row = $item + ['webhook_event_id' => $this->webhookEventId, 'created_at' => $now, 'updated_at' => $now];
        $row['payload'] = json_encode($item['payload']);

        // El índice único (channel, kind, external_id) ignora las reentregas.
        if (ChannelEvent::insertOrIgnore($row) > 0 || $item['kind'] !== 'status') {
            return;
        }

        // Ya existe: solo avanzar el estado (read puede llegar antes que delivered).
        $status = $item['status'];
        $query = ChannelEvent::where('channel', $item['channel'])
            ->where('kind', 'status')
            ->where('external_id', $item['external_id']);

        if ($status !== 'failed') {
            $rank = self::STATUS_RANK[$status] ?? null;
            if ($rank === null) {
                return;
            }
            $lower = array_keys(array_filter(self::STATUS_RANK, fn (int $r) => $r < $rank));
            $query->where(fn ($q) => $q->whereIn('status', $lower)->orWhereNull('status'));
        }

        $query->update([
            'status' => $status,
            'payload' => $row['payload'],
            'webhook_event_id' => $this->webhookEventId,
            'updated_at' => $now,
        ]);
    }
}
