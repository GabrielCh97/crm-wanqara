<?php

namespace App\Models;

use App\Events\ConversationActivity;
use App\Events\MessageChanged;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\URL;

/**
 * @property int $id
 * @property int $channel_id
 * @property string $contact_id
 * @property string $direction in | out
 * @property string $type text | image | video | audio | document | sticker | location | unsupported
 * @property string|null $body
 * @property string|null $media_path
 * @property string|null $media_mime
 * @property string|null $media_name
 * @property string|null $external_id
 * @property string|null $status pending | sent | delivered | read | failed
 * @property string|null $error
 * @property int|null $user_id
 */
class Message extends Model
{
    protected $guarded = [];

    // Cada alta o cambio llega en vivo al chat abierto y a la bandeja.
    protected static function booted(): void
    {
        static::saved(function (Message $m) {
            MessageChanged::dispatch($m);
            ConversationActivity::dispatch($m);
        });
    }

    public function channel(): BelongsTo
    {
        return $this->belongsTo(Channel::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** Leads de este contacto; comparten el historial. */
    public function leads(): Builder
    {
        return Lead::where('channel_id', $this->channel_id)->where('sender_id', $this->contact_id);
    }

    public function isVisibleTo(User $user): bool
    {
        return $this->leads()->visibleTo($user)->exists();
    }

    /** URL firmada y temporal para que Meta descargue el archivo al enviarlo. */
    public function publicMediaUrl(): string
    {
        return URL::temporarySignedRoute('messages.media.public', now()->addHour(), $this);
    }

    /** @return array<string, mixed> */
    public function toChat(): array
    {
        return [
            ...$this->only('id', 'direction', 'type', 'body', 'media_mime', 'media_name', 'status', 'error'),
            'media_url' => $this->media_path ? route('messages.media', $this) : null,
            'user' => $this->user?->name,
            'created_at' => $this->created_at?->toIso8601String(),
        ];
    }
}
