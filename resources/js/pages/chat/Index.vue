<script setup lang="ts">
import { Link, router, useForm } from '@inertiajs/vue3';
import { echo } from '@laravel/echo-vue';
import {
    AlertCircle,
    ArrowLeft,
    Check,
    CheckCheck,
    Clock,
    FileText,
    MapPin,
    MessagesSquare,
    Paperclip,
    SendHorizontal,
    SquareKanban,
    X,
} from '@lucide/vue';
import {
    computed,
    nextTick,
    onMounted,
    onUnmounted,
    ref,
    useTemplateRef,
    watch,
} from 'vue';
import { channelIcons } from '@/components/BrandIcons';
import Button from '@/components/Button.vue';
import { channelLabels, inputClass } from '@/lib/ui';
import { index, show } from '@/routes/chat';
import { store } from '@/routes/chat/messages';
import { update } from '@/routes/leads';
import { show as pipelineShow } from '@/routes/pipelines';

type Channel = keyof typeof channelLabels;
type Contact = {
    name: string | null;
    phone: string | null;
    channel: Channel | null;
};
type Conversation = Contact & {
    id: number;
    last: {
        direction: 'in' | 'out';
        type: string;
        body: string | null;
        at: string | null;
    } | null;
};
type Message = {
    id: number;
    direction: 'in' | 'out';
    type: string;
    body: string | null;
    media_mime: string | null;
    media_name: string | null;
    media_url: string | null;
    status: 'pending' | 'sent' | 'delivered' | 'read' | 'failed';
    error: string | null;
    user: string | null;
    created_at: string | null;
};

const props = defineProps<{
    conversations: Conversation[];
    pipelineIds: number[];
    lead:
        | (Contact & {
              id: number;
              pipeline_stage_id: number;
              assignee: string | null;
              pipeline: { id: number; name: string };
              can_reply: boolean;
          })
        | null;
    messages: Message[];
    stages: { id: number; name: string }[];
}>();

const label = (c: Contact) =>
    c.name ||
    c.phone ||
    (c.channel ? `Contacto de ${channelLabels[c.channel]}` : 'Sin nombre');

const typeLabels: Record<string, string> = {
    image: 'Imagen',
    sticker: 'Sticker',
    video: 'Video',
    audio: 'Audio',
    document: 'Archivo',
    location: 'Ubicación',
    unsupported: 'Mensaje no compatible',
};
const mediaTypes = ['image', 'sticker', 'video', 'audio', 'document'];

const preview = (c: Conversation) =>
    c.last
        ? (c.last.direction === 'out' ? 'Tú: ' : '') +
          (c.last.body || typeLabels[c.last.type] || '')
        : 'Sin mensajes';

const time = (iso: string | null) =>
    iso
        ? new Date(iso).toLocaleTimeString('es', {
              hour: '2-digit',
              minute: '2-digit',
          })
        : '';
const day = (iso: string | null) =>
    iso
        ? new Date(iso).toLocaleDateString('es', {
              day: 'numeric',
              month: 'long',
              year: 'numeric',
          })
        : '';
const shortDate = (iso: string | null | undefined) => {
    if (!iso) {
        return '';
    }

    const d = new Date(iso);

    return d.toDateString() === new Date().toDateString()
        ? time(iso)
        : d.toLocaleDateString('es', { day: 'numeric', month: 'short' });
};

// --- Mensajes en tiempo real ---
const messages = ref<Message[]>([...props.messages]);
watch(
    () => props.messages,
    (m) => (messages.value = [...m]),
);

const list = useTemplateRef('list');
const scrollDown = () =>
    nextTick(() => list.value?.scrollTo({ top: list.value.scrollHeight }));
watch(() => messages.value.length, scrollDown);

function upsert({ message }: { message: Message }): void {
    const i = messages.value.findIndex((m) => m.id === message.id);

    if (i === -1) {
        messages.value.push(message);
    } else {
        messages.value[i] = message;
    }
}

watch(
    () => props.lead?.id,
    (id, old) => {
        if (old) {
            echo().leave(`lead.${old}`);
        }

        if (id) {
            echo().private(`lead.${id}`).listen('.message.changed', upsert);
        }

        scrollDown();
    },
    { immediate: true },
);

// Los canales de pipeline solo avisan que hubo actividad; la bandeja se recarga del servidor.
let reloadTimer: ReturnType<typeof setTimeout> | undefined;
function reloadInbox(): void {
    clearTimeout(reloadTimer);
    reloadTimer = setTimeout(
        () => router.reload({ only: ['conversations'] }),
        500,
    );
}

onMounted(() =>
    props.pipelineIds.forEach((id) =>
        echo()
            .private(`pipeline.${id}`)
            .listen('.conversation.activity', reloadInbox),
    ),
);
onUnmounted(() => {
    clearTimeout(reloadTimer);
    props.pipelineIds.forEach((id) => echo().leave(`pipeline.${id}`));

    if (props.lead) {
        echo().leave(`lead.${props.lead.id}`);
    }
});

// Separador por día.
const rows = computed(() =>
    messages.value.map((m, i) => ({
        message: m,
        day:
            i === 0 ||
            day(messages.value[i - 1].created_at) !== day(m.created_at)
                ? day(m.created_at)
                : null,
    })),
);

const locationUrl = (body: string | null) =>
    `https://www.google.com/maps/search/?api=1&query=${encodeURIComponent(body ?? '')}`;

// --- Enviar ---
const form = useForm<{ body: string; file: File | null }>({
    body: '',
    file: null,
});
const fileInput = useTemplateRef('fileInput');
const canSend = computed(() => form.body.trim() !== '' || form.file !== null);

function pickFile(event: Event): void {
    form.file = (event.target as HTMLInputElement).files?.[0] ?? null;
}

function clearFile(): void {
    form.file = null;

    if (fileInput.value) {
        fileInput.value.value = '';
    }
}

function send(): void {
    if (!props.lead || form.processing || !canSend.value) {
        return;
    }

    form.submit(store(props.lead.id), {
        forceFormData: true,
        preserveScroll: true,
        onSuccess: () => {
            form.reset();
            clearFile();
        },
    });
}

// Enter envía; Shift+Enter hace un salto de línea.
function onKeydown(event: KeyboardEvent): void {
    if (event.key === 'Enter' && !event.shiftKey && !event.isComposing) {
        event.preventDefault();
        send();
    }
}

function moveStage(event: Event): void {
    router.patch(
        update(props.lead!.id).url,
        {
            pipeline_stage_id: Number(
                (event.target as HTMLSelectElement).value,
            ),
        },
        { preserveScroll: true },
    );
}
</script>

<template>
    <div
        class="grid h-[calc(100svh-8rem)] min-h-[28rem] overflow-hidden rounded-md bg-white shadow-card md:grid-cols-[20rem_1fr]"
    >
        <!-- Bandeja -->
        <aside
            :class="[
                'flex min-h-0 flex-col border-line md:border-r',
                lead && 'hidden md:flex',
            ]"
            aria-label="Conversaciones"
        >
            <h1 class="px-4 pt-4 pb-3 text-lg font-semibold text-ink">Chat</h1>
            <ul class="min-h-0 flex-1 overflow-y-auto pb-2">
                <li v-for="c in conversations" :key="c.id">
                    <Link
                        :href="show(c.id)"
                        :aria-current="lead?.id === c.id ? 'page' : undefined"
                        :class="[
                            'mx-2 flex items-center gap-3 rounded-md px-2 py-2.5 focus-visible:ring-3 focus-visible:ring-primary-100 focus-visible:outline-none',
                            lead?.id === c.id
                                ? 'bg-surface-selected'
                                : 'hover:bg-surface-hover',
                        ]"
                    >
                        <span
                            class="flex size-10 shrink-0 items-center justify-center rounded-full bg-surface-muted text-ink-soft"
                        >
                            <component
                                :is="channelIcons[c.channel]"
                                v-if="c.channel"
                                class="size-5"
                                :aria-label="channelLabels[c.channel]"
                            />
                        </span>
                        <span class="min-w-0 flex-1">
                            <span class="flex items-baseline gap-2">
                                <span
                                    class="min-w-0 flex-1 truncate font-medium text-ink"
                                    >{{ label(c) }}</span
                                >
                                <span class="shrink-0 text-xs text-ink-soft">{{
                                    shortDate(c.last?.at)
                                }}</span>
                            </span>
                            <span
                                class="block truncate text-sm text-ink-soft"
                                >{{ preview(c) }}</span
                            >
                        </span>
                    </Link>
                </li>
                <li
                    v-if="!conversations.length"
                    class="px-4 py-10 text-center text-sm text-ink-soft"
                >
                    Aún no tienes conversaciones. Aparecen cuando un contacto
                    escribe por un canal conectado.
                </li>
            </ul>
        </aside>

        <!-- Conversación -->
        <section
            v-if="lead"
            class="flex min-h-0 flex-col"
            :aria-label="`Conversación con ${label(lead)}`"
        >
            <header
                class="flex flex-wrap items-center gap-3 border-b border-line px-4 py-3"
            >
                <Button
                    :href="index()"
                    variant="text"
                    size="icon"
                    class="md:hidden"
                    aria-label="Volver a las conversaciones"
                >
                    <ArrowLeft aria-hidden="true" />
                </Button>
                <div class="min-w-0 flex-1">
                    <h2 class="flex items-center gap-2 font-semibold text-ink">
                        <component
                            :is="channelIcons[lead.channel]"
                            v-if="lead.channel"
                            class="size-4 shrink-0 text-ink-muted"
                            :aria-label="channelLabels[lead.channel]"
                        />
                        <span class="truncate">{{ label(lead) }}</span>
                    </h2>
                    <p class="truncate text-sm text-ink-soft">
                        {{ lead.phone && lead.name ? `${lead.phone} · ` : ''
                        }}{{
                            lead.assignee
                                ? `Asignado a ${lead.assignee}`
                                : 'Sin asignar'
                        }}
                    </p>
                </div>
                <label class="sr-only" for="chat-stage">Columna</label>
                <select
                    id="chat-stage"
                    :value="lead.pipeline_stage_id"
                    :disabled="!lead.can_reply"
                    :class="[inputClass, 'w-40']"
                    @change="moveStage"
                >
                    <option v-for="s in stages" :key="s.id" :value="s.id">
                        {{ s.name }}
                    </option>
                </select>
                <Button :href="pipelineShow(lead.pipeline.id)" variant="text">
                    <SquareKanban aria-hidden="true" />
                    {{ lead.pipeline.name }}
                </Button>
            </header>

            <ol
                ref="list"
                class="min-h-0 flex-1 space-y-2 overflow-y-auto bg-surface-muted p-4"
                aria-live="polite"
            >
                <li
                    v-if="!messages.length"
                    class="py-10 text-center text-sm text-ink-soft"
                >
                    Aún no hay mensajes con este contacto.
                </li>
                <template v-for="{ message: m, day: d } in rows" :key="m.id">
                    <li v-if="d" class="py-2 text-center">
                        <span
                            class="rounded-full bg-white px-3 py-1 text-xs text-ink-soft shadow-card"
                            >{{ d }}</span
                        >
                    </li>
                    <li
                        :class="[
                            'flex',
                            m.direction === 'out'
                                ? 'justify-end'
                                : 'justify-start',
                        ]"
                    >
                        <div
                            :class="[
                                'max-w-[min(32rem,85%)] rounded-lg px-3 py-2 text-sm text-ink shadow-card',
                                m.direction === 'out'
                                    ? 'bg-surface-selected'
                                    : 'bg-white',
                            ]"
                        >
                            <template v-if="m.media_url">
                                <a
                                    v-if="
                                        m.type === 'image' ||
                                        m.type === 'sticker'
                                    "
                                    :href="m.media_url"
                                    target="_blank"
                                    rel="noopener"
                                >
                                    <img
                                        :src="m.media_url"
                                        :alt="
                                            m.media_name ?? typeLabels[m.type]
                                        "
                                        loading="lazy"
                                        class="max-h-72 rounded-md object-contain"
                                    />
                                </a>
                                <video
                                    v-else-if="m.type === 'video'"
                                    :src="m.media_url"
                                    controls
                                    preload="metadata"
                                    class="max-h-72 rounded-md"
                                />
                                <audio
                                    v-else-if="m.type === 'audio'"
                                    :src="m.media_url"
                                    controls
                                    preload="metadata"
                                    class="max-w-full"
                                />
                                <a
                                    v-else
                                    :href="m.media_url"
                                    class="flex items-center gap-2 rounded-md bg-white/60 p-2 font-medium text-primary-500 hover:underline"
                                >
                                    <FileText
                                        class="size-5 shrink-0"
                                        aria-hidden="true"
                                    />
                                    <span class="truncate">{{
                                        m.media_name ?? 'Descargar archivo'
                                    }}</span>
                                </a>
                            </template>
                            <p
                                v-else-if="mediaTypes.includes(m.type)"
                                class="flex items-center gap-2 text-ink-soft italic"
                            >
                                <Clock class="size-4" aria-hidden="true" />
                                {{ typeLabels[m.type] }}: descargando archivo…
                            </p>

                            <a
                                v-if="m.type === 'location'"
                                :href="locationUrl(m.body)"
                                target="_blank"
                                rel="noopener"
                                class="flex items-center gap-2 font-medium text-primary-500 hover:underline"
                            >
                                <MapPin
                                    class="size-4 shrink-0"
                                    aria-hidden="true"
                                />
                                {{ m.body || 'Ver ubicación' }}
                            </a>
                            <p
                                v-else-if="m.type === 'unsupported'"
                                class="text-ink-soft italic"
                            >
                                Este tipo de mensaje no se puede mostrar aquí.
                            </p>
                            <p
                                v-else-if="m.body"
                                :class="[
                                    'break-words whitespace-pre-wrap',
                                    mediaTypes.includes(m.type) && 'mt-1.5',
                                ]"
                            >
                                {{ m.body }}
                            </p>

                            <p
                                class="mt-1 flex items-center justify-end gap-1 text-[11px] text-ink-soft"
                            >
                                <span v-if="m.direction === 'out' && m.user"
                                    >{{ m.user }} ·</span
                                >
                                {{ time(m.created_at) }}
                                <template v-if="m.direction === 'out'">
                                    <Clock
                                        v-if="m.status === 'pending'"
                                        class="size-3.5"
                                        aria-label="Enviando"
                                    />
                                    <Check
                                        v-else-if="m.status === 'sent'"
                                        class="size-3.5"
                                        aria-label="Enviado"
                                    />
                                    <CheckCheck
                                        v-else-if="m.status === 'delivered'"
                                        class="size-3.5"
                                        aria-label="Entregado"
                                    />
                                    <CheckCheck
                                        v-else-if="m.status === 'read'"
                                        class="size-3.5 text-info"
                                        aria-label="Leído"
                                    />
                                    <AlertCircle
                                        v-else
                                        class="size-3.5 text-error-ink"
                                        aria-label="No enviado"
                                    />
                                </template>
                            </p>
                            <p
                                v-if="m.status === 'failed'"
                                class="mt-1 text-xs text-error-ink"
                            >
                                No se envió{{ m.error ? `: ${m.error}` : '.' }}
                            </p>
                        </div>
                    </li>
                </template>
            </ol>

            <form
                v-if="lead.can_reply"
                class="border-t border-line p-3"
                @submit.prevent="send"
            >
                <p
                    v-if="form.errors.body || form.errors.file"
                    class="mb-2 text-sm text-error-ink"
                    role="alert"
                >
                    {{ form.errors.body || form.errors.file }}
                </p>
                <div
                    v-if="form.file"
                    class="mb-2 flex w-fit max-w-full items-center gap-2 rounded-md bg-surface-muted py-1 pr-1 pl-3 text-sm text-ink"
                >
                    <Paperclip class="size-4 shrink-0" aria-hidden="true" />
                    <span class="truncate">{{ form.file.name }}</span>
                    <button
                        type="button"
                        class="flex size-8 items-center justify-center rounded-md text-ink-soft hover:bg-surface-hover hover:text-ink"
                        aria-label="Quitar archivo"
                        @click="clearFile"
                    >
                        <X class="size-4" aria-hidden="true" />
                    </button>
                </div>
                <div class="flex items-end gap-2">
                    <input
                        id="chat-file"
                        ref="fileInput"
                        type="file"
                        class="peer sr-only"
                        @change="pickFile"
                    />
                    <label
                        for="chat-file"
                        class="flex size-10 shrink-0 cursor-pointer items-center justify-center rounded-md text-ink-soft peer-focus-visible:ring-3 peer-focus-visible:ring-primary-100 hover:bg-surface-hover hover:text-ink"
                        title="Adjuntar archivo"
                    >
                        <Paperclip class="size-5" aria-hidden="true" />
                        <span class="sr-only">Adjuntar archivo</span>
                    </label>
                    <label class="sr-only" for="chat-body">Mensaje</label>
                    <textarea
                        id="chat-body"
                        v-model="form.body"
                        rows="1"
                        maxlength="4096"
                        placeholder="Escribe un mensaje"
                        :class="[
                            inputClass,
                            'max-h-40 min-h-10 flex-1 resize-y py-2',
                        ]"
                        @keydown="onKeydown"
                    />
                    <Button
                        size="icon"
                        :loading="form.processing"
                        :disabled="!canSend"
                        aria-label="Enviar"
                    >
                        <SendHorizontal aria-hidden="true" />
                    </Button>
                </div>
            </form>
            <p
                v-else
                class="border-t border-line px-4 py-3 text-sm text-ink-soft"
            >
                {{
                    lead.channel
                        ? 'Puedes ver esta conversación, pero no responderla.'
                        : 'Este lead se creó a mano y no tiene un canal para chatear.'
                }}
            </p>
        </section>

        <div v-else class="hidden items-center justify-center md:flex">
            <div class="flex flex-col items-center gap-3 p-6 text-center">
                <span
                    class="flex size-12 items-center justify-center rounded-full bg-surface-selected text-primary-500"
                    aria-hidden="true"
                >
                    <MessagesSquare class="size-6" />
                </span>
                <p class="font-medium text-ink">Elige una conversación</p>
                <p class="max-w-sm text-ink-soft">
                    Aquí ves y respondes los mensajes de WhatsApp, Messenger,
                    Instagram y TikTok.
                </p>
            </div>
        </div>
    </div>
</template>
