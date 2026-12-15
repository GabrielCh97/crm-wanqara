<?php

namespace App\Jobs;

use App\Messaging\ProviderRegistry;
use App\Models\Message;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\Mime\MimeTypes;

/** Guarda en disco el adjunto recibido: los enlaces de Meta vencen en pocos días. */
class DownloadMessageMedia implements ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    /** @var list<int> */
    public array $backoff = [30, 300];

    /** @param array<string, ?string> $media {id|url, mime?, name?} */
    public function __construct(public int $messageId, public array $media)
    {
        $this->onQueue('webhooks');
    }

    public function handle(): void
    {
        $message = Message::with('channel')->find($this->messageId);

        if (! $message || $message->media_path) {
            return;
        }

        [$bytes, $mime] = ProviderRegistry::get(ProviderRegistry::keyForChannel($message->channel->type))
            ->downloadMedia($message->channel, $this->media);

        $mime = strtok((string) ($mime ?? $this->media['mime'] ?? 'application/octet-stream'), ';');
        $ext = MimeTypes::getDefault()->getExtensions($mime)[0] ?? 'bin';
        $path = "messages/{$message->channel_id}/{$message->id}.{$ext}";

        Storage::put($path, $bytes);
        $message->update(['media_path' => $path, 'media_mime' => $mime]);
    }

    public function failed(): void
    {
        Message::whereKey($this->messageId)->update(['error' => 'No se pudo descargar el archivo.']);
    }
}
