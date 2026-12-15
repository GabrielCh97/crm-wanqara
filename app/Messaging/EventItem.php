<?php

namespace App\Messaging;

/**
 * Un evento normalizado. "contact" y "content" no se guardan en channel_events: alimentan el lead y el chat.
 *
 * content: lista de partes del mensaje, cada una {type, body, media}; media = {id|url, mime?, name?}.
 */
final class EventItem
{
    /**
     * Sin id utilizable devuelve null; el JSON crudo queda en webhook_events.
     *
     * @param  array<mixed>  $payload
     * @param  array{source?: mixed, ad_id?: mixed, ref?: mixed, ctwa_clid?: mixed}  $referral
     * @param  array{name?: mixed, phone?: mixed}  $contact
     * @param  list<array{type: string, body?: ?string, media?: ?array<string, ?string>}>  $content
     * @return array{channel: string, kind: string, external_id: string, account_id: ?string, sender_id: ?string, status: ?string, source: ?string, ad_id: ?string, ref: ?string, ctwa_clid: ?string, payload: array<mixed>, contact: array{name: ?string, phone: ?string}, content: list<array{type: string, body?: ?string, media?: ?array<string, ?string>}>}|null
     */
    public static function make(string $channel, string $kind, mixed $externalId, mixed $account, mixed $sender, mixed $status, array $payload, array $referral = [], array $contact = [], array $content = []): ?array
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
            'contact' => ['name' => $text($contact['name'] ?? null), 'phone' => $text($contact['phone'] ?? null)],
            'content' => $content,
        ];
    }
}
