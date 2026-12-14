<?php

namespace App\Jobs;

use App\Models\MetaChannel;
use App\Models\MetaEvent;
use App\Models\WebhookEvent;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Turns one raw Meta webhook (possibly many entries / events) into deduplicated meta_events rows.
 * Safe to retry: every write is idempotent.
 */
class ProcessMetaWebhook implements ShouldQueue
{
    use Queueable;

    public int $tries = 5;

    /** @var list<int> */
    public array $backoff = [10, 60, 300, 900];

    /** Statuses only move forward; "failed" always applies. */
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

        $items = self::extract($event->payload ?? []);

        foreach (collect($items)->unique(fn ($i) => $i['channel'].'|'.$i['account_id']) as $item) {
            if ($item['account_id'] !== null) {
                // Signed events from this account prove the subscription works.
                MetaChannel::firstOrCreate(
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

        WebhookEvent::whereKey($this->webhookEventId)->update(['error_message' => $message]);
        WebhookEvent::create([
            'event_type' => WebhookEvent::PROCESSING_ERROR,
            'success' => false,
            'error_message' => $message,
            'payload' => ['webhook_event_id' => $this->webhookEventId],
        ]);
        Log::error('Meta webhook processing failed', ['webhook_event_id' => $this->webhookEventId, 'error' => $message]);
    }

    /**
     * @param  array{channel: string, kind: string, external_id: string, account_id: ?string, sender_id: ?string, status: ?string, payload: array<mixed>}  $item
     */
    private function store(array $item): void
    {
        $now = now();
        $row = $item + ['webhook_event_id' => $this->webhookEventId, 'created_at' => $now, 'updated_at' => $now];
        $row['payload'] = json_encode($item['payload']);

        // The unique (kind, external_id) index makes Meta's re-deliveries a no-op.
        if (MetaEvent::insertOrIgnore($row) > 0 || $item['kind'] !== 'status') {
            return;
        }

        // Status row already exists: only advance it (read may arrive before delivered).
        $status = $item['status'];
        $query = MetaEvent::where('kind', 'status')->where('external_id', $item['external_id']);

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
     * Flattens every entry / change / messaging item of a Meta webhook payload.
     *
     * @param  array<mixed>  $payload
     * @return list<array{channel: string, kind: string, external_id: string, account_id: ?string, sender_id: ?string, status: ?string, payload: array<mixed>}>
     */
    public static function extract(array $payload): array
    {
        $object = $payload['object'] ?? null;
        $items = [];

        foreach ($payload['entry'] ?? [] as $entry) {
            if ($object === 'whatsapp_business_account') {
                foreach ($entry['changes'] ?? [] as $change) {
                    $value = $change['value'] ?? [];
                    $account = $value['metadata']['phone_number_id'] ?? null;

                    foreach ($value['messages'] ?? [] as $m) {
                        // "from" can be missing for users with a username; from_user_id (BSUID) is always there.
                        $items[] = self::item('whatsapp', 'message', $m['id'] ?? null, $account, $m['from'] ?? $m['from_user_id'] ?? null, null, $m);
                    }
                    foreach ($value['statuses'] ?? [] as $s) {
                        $items[] = self::item('whatsapp', 'status', $s['id'] ?? null, $account, $s['recipient_id'] ?? $s['recipient_user_id'] ?? null, $s['status'] ?? null, $s);
                    }
                }

                continue;
            }

            if ($object !== 'page' && $object !== 'instagram') {
                continue;
            }

            $channel = $object === 'page' ? 'messenger' : 'instagram';
            $account = isset($entry['id']) ? (string) $entry['id'] : null;

            foreach ($entry['messaging'] ?? [] as $msg) {
                // Deliveries, reads, reactions etc. stay in webhook_events only for now.
                if (isset($msg['message']['mid'])) {
                    $items[] = self::item($channel, 'message', $msg['message']['mid'], $account, $msg['sender']['id'] ?? null, null, $msg);
                }
            }

            foreach ($entry['changes'] ?? [] as $change) {
                $value = $change['value'] ?? [];
                $field = $change['field'] ?? null;

                $commentId = match (true) {
                    $object === 'page' && $field === 'feed' && ($value['item'] ?? null) === 'comment' => $value['comment_id'] ?? null,
                    // Business Login sends value.id, Facebook Login for Business sends value.comment_id.
                    $object === 'instagram' && $field === 'comments' => $value['comment_id'] ?? $value['id'] ?? null,
                    default => null,
                };

                $items[] = self::item($channel, 'comment', $commentId, $account, $value['from']['id'] ?? null, null, $value);
            }
        }

        return array_values(array_filter($items));
    }

    /**
     * @param  array<mixed>  $payload
     * @return array{channel: string, kind: string, external_id: string, account_id: ?string, sender_id: ?string, status: ?string, payload: array<mixed>}|null
     */
    private static function item(string $channel, string $kind, mixed $externalId, mixed $account, mixed $sender, mixed $status, array $payload): ?array
    {
        if (! is_scalar($externalId) || (string) $externalId === '') {
            return null;
        }

        return [
            'channel' => $channel,
            'kind' => $kind,
            'external_id' => (string) $externalId,
            'account_id' => is_scalar($account) ? (string) $account : null,
            'sender_id' => is_scalar($sender) ? (string) $sender : null,
            'status' => is_string($status) ? $status : null,
            'payload' => $payload,
        ];
    }
}
