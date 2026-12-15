<?php

namespace App\Messaging;

final class EventItem
{
    /**
     * Sin id utilizable devuelve null; el JSON crudo queda en webhook_events.
     *
     * @param  array<mixed>  $payload
     * @param  array{source?: mixed, ad_id?: mixed, ref?: mixed, ctwa_clid?: mixed}  $referral
     * @return array{channel: string, kind: string, external_id: string, account_id: ?string, sender_id: ?string, status: ?string, source: ?string, ad_id: ?string, ref: ?string, ctwa_clid: ?string, payload: array<mixed>}|null
     */
    public static function make(string $channel, string $kind, mixed $externalId, mixed $account, mixed $sender, mixed $status, array $payload, array $referral = []): ?array
    {
        $text = fn (mixed $v): ?string => is_scalar($v) && (string) $v !== '' ? (string) $v : null;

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
            'source' => $text($referral['source'] ?? null),
            'ad_id' => $text($referral['ad_id'] ?? null),
            'ref' => $text($referral['ref'] ?? null),
            'ctwa_clid' => $text($referral['ctwa_clid'] ?? null),
            'payload' => $payload,
        ];
    }
}
