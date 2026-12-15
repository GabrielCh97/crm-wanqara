<?php

namespace App\Jobs;

use App\Messaging\ProviderRegistry;
use App\Models\Channel;
use App\Models\ChannelEvent;
use App\Models\Lead;
use App\Models\Message;
use App\Models\Pipeline;
use App\Models\WebhookEvent;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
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
        $row = Arr::except($item, ['contact', 'content']) + ['webhook_event_id' => $this->webhookEventId, 'created_at' => $now, 'updated_at' => $now];
        $row['payload'] = json_encode($item['payload']);

        // El índice único (channel, kind, external_id) ignora las reentregas.
        // En una transacción: si el lead o el mensaje fallan, el evento tampoco queda y el reintento crea todo.
        $inserted = DB::transaction(function () use ($row, $item) {
            if (ChannelEvent::insertOrIgnore($row) === 0) {
                return false;
            }
            if (in_array($item['kind'], ['message', 'referral'], true)) {
                $this->createLead($item);
            }
            if (in_array($item['kind'], ['message', 'echo'], true)) {
                $this->storeMessages($item, $item['kind'] === 'echo' ? 'out' : 'in');
            }

            return true;
        });

        if ($item['kind'] === 'status') {
            $this->updateMessageStatus($item);
        }

        if ($inserted) {
            return;
        }

        if ($item['kind'] !== 'status') {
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

    /**
     * Guarda en el chat cada parte del mensaje y pide descargar sus adjuntos.
     *
     * @param  array{channel: string, external_id: string, account_id: ?string, sender_id: ?string, content: list<array{type: string, body?: ?string, media?: ?array<string, ?string>}>}  $item
     */
    private function storeMessages(array $item, string $direction): void
    {
        $channel = $item['account_id'] === null ? null
            : Channel::where('type', $item['channel'])->where('external_id', $item['account_id'])->first();

        if (! $channel || $item['sender_id'] === null) {
            return;
        }

        // shortcut: un eco puede llegar antes de que SendMessage guarde el mid y duplicarse; ignorar ecos recientes si pasa.
        if ($direction === 'out' && Message::where('channel_id', $channel->id)->where('external_id', $item['external_id'])->exists()) {
            return;
        }

        foreach ($item['content'] as $part) {
            $media = array_filter($part['media'] ?? []);
            $message = Message::create([
                'channel_id' => $channel->id,
                'contact_id' => $item['sender_id'],
                'direction' => $direction,
                'type' => $part['type'],
                'body' => $part['body'] ?? null,
                'media_mime' => $media['mime'] ?? null,
                'media_name' => $media['name'] ?? null,
                'external_id' => $item['external_id'],
                'status' => $direction === 'out' ? 'sent' : null,
            ]);

            if (isset($media['id']) || isset($media['url'])) {
                DownloadMessageMedia::dispatch($message->id, $media)->afterCommit();
            }
        }
    }

    /**
     * Estados de WhatsApp sobre lo que enviamos; solo avanzan, salvo "failed".
     *
     * @param  array{external_id: string, status: ?string, payload: array<mixed>}  $item
     */
    private function updateMessageStatus(array $item): void
    {
        $rank = fn (?string $s) => self::STATUS_RANK[$s] ?? 0;

        Message::where('external_id', $item['external_id'])->where('direction', 'out')->get()
            ->each(function (Message $m) use ($item, $rank) {
                if ($item['status'] === 'failed') {
                    $m->update(['status' => 'failed', 'error' => $item['payload']['errors'][0]['message'] ?? $item['payload']['errors'][0]['title'] ?? 'No se pudo entregar.']);
                } elseif ($rank($item['status']) > $rank($m->status)) {
                    $m->update(['status' => $item['status']]);
                }
            });
    }

    /**
     * Primer mensaje de un contacto: lead sin asignar en la primera columna abierta del pipeline del canal
     * (o del predeterminado). Si ya tiene uno abierto en ese canal, no se duplica.
     *
     * @param  array{channel: string, account_id: ?string, sender_id: ?string, contact: array{name: ?string, phone: ?string}}  $item
     */
    private function createLead(array $item): void
    {
        if ($item['sender_id'] === null) {
            return;
        }

        $channel = $item['account_id'] === null ? null
            : Channel::where('type', $item['channel'])->where('external_id', $item['account_id'])->first();
        $stage = ($channel?->pipeline ?? Pipeline::where('is_default', true)->first())?->entryStage();

        if ($stage === null) {
            return;
        }

        // Dos webhooks del mismo contacto pueden procesarse a la vez en workers distintos.
        Cache::lock("lead:{$item['channel']}:{$item['sender_id']}", 10)->block(5, function () use ($item, $channel, $stage) {
            $open = Lead::where('sender_id', $item['sender_id'])
                ->where('channel_id', $channel?->id)
                ->whereHas('stage', fn ($q) => $q->where('type', 'open'))
                ->exists();

            if (! $open) {
                Lead::create([
                    'pipeline_stage_id' => $stage->id,
                    'channel_id' => $channel?->id,
                    'sender_id' => $item['sender_id'],
                    'name' => $item['contact']['name'],
                    'phone' => $item['contact']['phone'],
                    'position' => (int) Lead::where('pipeline_stage_id', $stage->id)->max('position') + 1,
                ]);
            }
        });
    }
}
