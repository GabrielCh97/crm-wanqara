<?php

namespace App\Messaging;

use App\Models\Channel;
use App\Models\Message;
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

    /** Envía un mensaje saliente ya guardado y devuelve su id en el proveedor. Lanza excepción si falla. */
    public function send(Channel $channel, Message $message): string;

    /**
     * Descarga un adjunto recibido.
     *
     * @param  array<string, ?string>  $media  {id|url, mime?, name?}
     * @return array{0: string, 1: ?string} contenido y tipo MIME
     */
    public function downloadMedia(Channel $channel, array $media): array;
}
