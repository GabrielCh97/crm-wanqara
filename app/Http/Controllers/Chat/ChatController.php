<?php

namespace App\Http\Controllers\Chat;

use App\Http\Controllers\Controller;
use App\Jobs\SendMessage;
use App\Models\Lead;
use App\Models\Message;
use App\Models\Pipeline;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\HeaderUtils;

class ChatController extends Controller
{
    public function index(Request $request): Response
    {
        return $this->render($request->user(), null);
    }

    public function show(Request $request, Lead $lead): Response
    {
        Gate::authorize('view', $lead);

        return $this->render($request->user(), $lead);
    }

    /** Texto, archivo o ambos (el archivo primero). Solo quien puede editar el lead le escribe. */
    public function store(Request $request, Lead $lead): RedirectResponse
    {
        Gate::authorize('update', $lead);
        abort_if($lead->channel_id === null, 422, 'Este lead no tiene un canal para chatear.');

        $data = $request->validate([
            'body' => ['nullable', 'string', 'max:4096', 'required_without:file'],
            // WhatsApp acepta hasta 16 MB en video y audio; Meta rechaza y explica lo que no soporte.
            'file' => ['nullable', 'file', 'max:16384'],
        ]);

        $base = ['channel_id' => $lead->channel_id, 'contact_id' => $lead->sender_id, 'direction' => 'out', 'status' => 'pending', 'user_id' => $request->user()->id];
        $messages = [];

        if ($file = $request->file('file')) {
            $mime = (string) $file->getMimeType();
            $messages[] = Message::create($base + [
                'type' => self::typeFor($mime),
                'media_path' => $file->store("messages/{$lead->channel_id}"),
                'media_mime' => $mime,
                'media_name' => $file->getClientOriginalName(),
            ]);
        }

        if (filled($data['body'] ?? null)) {
            $messages[] = Message::create($base + ['type' => 'text', 'body' => $data['body']]);
        }

        foreach ($messages as $message) {
            SendMessage::dispatch($message->id);
        }

        return back();
    }

    public function media(Request $request, Message $message): BinaryFileResponse
    {
        abort_unless($message->media_path && $message->isVisibleTo($request->user()), 404);

        return $this->file($message);
    }

    /** Para que Meta descargue lo que enviamos; protegido por firma temporal (ruta "signed"). */
    public function publicMedia(Message $message): BinaryFileResponse
    {
        abort_unless($message->media_path && $message->direction === 'out', 404);

        return $this->file($message);
    }

    private function render(User $user, ?Lead $lead): Response
    {
        $lead?->load(['stage.pipeline', 'channel', 'assignee:id,name']);

        return Inertia::render('chat/Index', [
            'conversations' => fn () => $this->conversations($user),
            'pipelineIds' => fn () => Pipeline::visibleTo($user)->pluck('id'),
            'lead' => $lead ? [
                ...$lead->only('id', 'name', 'phone', 'pipeline_stage_id', 'assigned_to'),
                'channel' => $lead->channel?->type,
                'assignee' => $lead->assignee?->name,
                'pipeline' => $lead->stage->pipeline->only('id', 'name'),
                'can_reply' => $lead->channel_id !== null && $user->can('update', $lead),
            ] : null,
            // shortcut: últimos 200 mensajes; paginar hacia atrás si las conversaciones son más largas.
            'messages' => $lead?->channel_id
                ? Message::where('channel_id', $lead->channel_id)->where('contact_id', $lead->sender_id)
                    ->with('user:id,name')->latest('id')->limit(200)->get()->reverse()->values()
                    ->map(fn (Message $m) => $m->toChat())
                : [],
            'stages' => $lead ? $lead->stage->pipeline->stages()->orderBy('position')->get(['id', 'name']) : [],
        ]);
    }

    /**
     * Una fila por contacto (su lead visible más reciente), ordenadas por último mensaje.
     *
     * @return list<array<string, mixed>>
     */
    private function conversations(User $user): array
    {
        $last = Message::select('id')->whereColumn('messages.channel_id', 'leads.channel_id')
            ->whereColumn('messages.contact_id', 'leads.sender_id')->latest('id')->limit(1);

        // shortcut: las 300 más recientes; buscar/paginar si la bandeja crece mucho.
        $leads = Lead::visibleTo($user)->whereNotNull('channel_id')
            ->select('leads.*')->addSelect(['last_message_id' => $last])
            ->with('channel:id,type')
            ->orderByDesc('last_message_id')->orderByDesc('id')->limit(300)->get()
            ->unique(fn (Lead $l) => $l->channel_id.'|'.$l->sender_id)->take(100);

        $messages = Message::whereIn('id', $leads->pluck('last_message_id')->filter())->get()->keyBy('id');

        return $leads->map(function (Lead $l) use ($messages) {
            $m = $messages[$l->last_message_id] ?? null;

            return [
                ...$l->only('id', 'name', 'phone'),
                'channel' => $l->channel?->type,
                'last' => $m ? ['direction' => $m->direction, 'type' => $m->type, 'body' => $m->body, 'at' => $m->created_at?->toIso8601String()] : null,
            ];
        })->values()->all();
    }

    private function file(Message $message): BinaryFileResponse
    {
        $mime = (string) $message->media_mime;
        // Solo imagen, video y audio se muestran en línea; el resto (HTML, SVG...) se descarga para no ejecutarse aquí.
        $inline = preg_match('#^(image/(?!svg)|video/|audio/)#', $mime) === 1;
        $name = $message->media_name ?? basename($message->media_path);
        $fallback = preg_replace('/[^A-Za-z0-9._-]/', '_', Str::ascii($name)) ?: 'archivo';

        return response()->file(Storage::path($message->media_path), [
            'Content-Type' => $inline ? $mime : 'application/octet-stream',
            'Content-Disposition' => HeaderUtils::makeDisposition($inline ? 'inline' : 'attachment', $name, $fallback),
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    public static function typeFor(string $mime): string
    {
        return match (true) {
            str_starts_with($mime, 'image/') && $mime !== 'image/svg+xml' => 'image',
            str_starts_with($mime, 'video/') => 'video',
            str_starts_with($mime, 'audio/') => 'audio',
            default => 'document',
        };
    }
}
