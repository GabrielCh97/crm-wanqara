<?php

namespace App\Messaging;

use App\Models\ProviderSetting;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** Estrategia: lo que cambia entre proveedores de mensajería (Meta, TikTok...). */
interface MessagingProvider
{
    public function label(): string;

    /** @return list<string> */
    public function channels(): array;

    /** Null si el proveedor no tiene handshake GET. */
    public function handshake(Request $request, ProviderSetting $settings): ?Response;

    /** Null si la firma es válida; si no, el motivo. */
    public function signatureError(Request $request, ProviderSetting $settings): ?string;

    /**
     * @param  array<mixed>  $payload
     * @return list<array{channel: string, kind: string, external_id: string, account_id: ?string, sender_id: ?string, status: ?string, payload: array<mixed>}>
     */
    public function extract(array $payload): array;

    /** @return array<string, mixed> */
    public function credentialRules(): array;

    public function scopeEvents(Builder $query, string $channel): void;
}
