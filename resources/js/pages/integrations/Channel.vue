<script setup lang="ts">
import { Form, router, useForm, usePage } from '@inertiajs/vue3';
import { Copy, Pencil, Plus, RefreshCw, Trash2, Wand2 } from '@lucide/vue';
import { computed, ref } from 'vue';
import { toast } from 'vue-sonner';
import IntegrationController from '@/actions/App/Http/Controllers/Integrations/IntegrationController';
import Badge from '@/components/Badge.vue';
import Button from '@/components/Button.vue';
import Card from '@/components/Card.vue';
import ChannelFields from '@/components/ChannelFields.vue';
import type { Channel, ChannelType } from '@/components/ChannelFields.vue';
import Field from '@/components/Field.vue';
import Modal from '@/components/Modal.vue';
import PageHeader from '@/components/PageHeader.vue';
import { channelLabels, inputClass } from '@/lib/ui';

type WebhookEvent = {
    id: number;
    event_type: string;
    response_status: number | null;
    success: boolean;
    processed: boolean;
    error_message: string | null;
    payload: unknown;
    created_at: string | null;
};

const props = defineProps<{
    type: ChannelType;
    provider: { key: string; label: string; channels: ChannelType[] };
    callbackUrl: string;
    // null: el proveedor no usa verify token (TikTok).
    verifyToken: string | null;
    appSecretSource: 'database' | 'env' | null;
    channels: Channel[];
    events: WebhookEvent[];
}>();

const copyText = {
    whatsapp: {
        description: 'Tus números de WhatsApp Business.',
        list: 'Números',
        item: 'Número',
        where: 'En Meta: WhatsApp → Configuración → Webhook. Suscribe «messages».',
    },
    messenger: {
        description: 'Tus páginas de Facebook.',
        list: 'Páginas',
        item: 'Página',
        where: 'En Meta: Messenger → Configuración de la API → Webhooks. Suscribe «messages», «messaging_postbacks», «messaging_referrals» y «feed».',
    },
    instagram: {
        description: 'Tus cuentas profesionales de Instagram.',
        list: 'Cuentas',
        item: 'Cuenta',
        where: 'En Meta: Instagram → Configuración de la API → Webhooks. Suscribe «messages», «messaging_postbacks», «messaging_referral» y «comments».',
    },
    tiktok: {
        description: 'Tus cuentas Business de TikTok.',
        list: 'Cuentas',
        item: 'Cuenta',
        where: 'En TikTok for Business: registra esta URL como webhook de Business Messaging (evento DIRECT_MESSAGE).',
    },
} as const;

const text = computed(() => copyText[props.type]);

const sharedWith = computed(() =>
    props.provider.channels.map((c) => channelLabels[c]).join(', '),
);

// Solo para la interfaz: el controlador revisa el mismo permiso.
const page = usePage();
const can = (action: 'create' | 'edit' | 'delete') =>
    page.props.auth.can[`${props.type}.${action}`] ?? false;
const title = computed(() => channelLabels[props.type]);

const eventLabels: Record<string, string> = {
    webhook_verification: 'Verificación OK',
    webhook_verification_failed: 'Verificación fallida',
    webhook_incoming: 'Evento recibido',
    webhook_bad_signature: 'Firma inválida',
    webhook_processing_error: 'Error al procesar',
};

const token = ref(props.verifyToken ?? '');

function generateToken(): void {
    const bytes = crypto.getRandomValues(new Uint8Array(24));
    token.value = Array.from(bytes, (b) =>
        b.toString(16).padStart(2, '0'),
    ).join('');
}

async function copy(value: string): Promise<void> {
    try {
        // navigator.clipboard solo existe en HTTPS/localhost; Laragon (*.test) usa HTTP.
        if (navigator.clipboard) {
            await navigator.clipboard.writeText(value);
        } else {
            const area = document.createElement('textarea');
            area.value = value;
            document.body.appendChild(area);
            area.select();
            document.execCommand('copy');
            area.remove();
        }

        toast.success('Copiado al portapapeles');
    } catch {
        toast.error('No se pudo copiar; selecciónalo y cópialo a mano');
    }
}

// null = agregando uno nuevo.
const editing = ref<Channel | null>(null);
const formOpen = ref(false);

function openForm(channel: Channel | null): void {
    editing.value = channel;
    formOpen.value = true;
}

const deleting = ref<Channel | null>(null);
const deleteOpen = ref(false);
const deleteForm = useForm({});

function askDelete(channel: Channel): void {
    deleting.value = channel;
    deleteOpen.value = true;
}

function deleteChannel(): void {
    deleteForm.submit(
        IntegrationController.destroyChannel(deleting.value!.id),
        {
            preserveScroll: true,
            onSuccess: () => (deleteOpen.value = false),
        },
    );
}

function formatDate(value: string | null): string {
    return value ? new Date(value).toLocaleString('es-EC') : '';
}

function reload(): void {
    router.reload({ only: ['channels', 'events'] });
}
</script>

<template>
    <PageHeader :title="title" :description="text.description" />

    <div class="grid gap-5">
        <Card
            :title="`Conexión con ${provider.label}`"
            :description="
                provider.channels.length > 1
                    ? `Es la misma para ${sharedWith}.`
                    : undefined
            "
        >
            <Form
                v-bind="IntegrationController.update.form(type)"
                class="grid gap-4"
                v-slot="{ errors, processing }"
                :options="{ preserveScroll: true }"
                reset-on-success
                :reset="['app_secret']"
            >
                <Field id="callback_url" label="URL de callback" v-slot="f">
                    <div class="flex gap-2">
                        <input
                            :id="f.id"
                            :value="callbackUrl"
                            readonly
                            :class="inputClass"
                        />
                        <Button
                            type="button"
                            variant="text"
                            size="icon"
                            class="border border-line-input"
                            aria-label="Copiar URL"
                            @click="copy(callbackUrl)"
                        >
                            <Copy aria-hidden="true" />
                        </Button>
                    </div>
                </Field>

                <fieldset
                    :disabled="!can('edit')"
                    class="grid gap-4 md:grid-cols-2"
                >
                    <Field
                        v-if="verifyToken !== null"
                        id="verify_token"
                        label="Verify Token"
                        required
                        :error="errors.verify_token"
                        v-slot="f"
                    >
                        <div class="flex gap-2">
                            <input
                                :id="f.id"
                                v-model="token"
                                name="verify_token"
                                required
                                autocomplete="off"
                                placeholder="Invéntalo o pulsa la varita"
                                :aria-invalid="f.invalid"
                                :aria-describedby="f.describedBy"
                                :class="inputClass"
                            />
                            <Button
                                type="button"
                                variant="text"
                                size="icon"
                                class="border border-line-input"
                                aria-label="Generar token"
                                @click="generateToken"
                            >
                                <Wand2 aria-hidden="true" />
                            </Button>
                            <Button
                                type="button"
                                variant="text"
                                size="icon"
                                class="border border-line-input"
                                aria-label="Copiar token"
                                :disabled="!token"
                                @click="copy(token)"
                            >
                                <Copy aria-hidden="true" />
                            </Button>
                        </div>
                    </Field>

                    <Field
                        id="app_secret"
                        :label="
                            provider.key === 'tiktok'
                                ? 'Client Secret'
                                : 'App Secret'
                        "
                        :error="errors.app_secret"
                    >
                        <template #aside>
                            <Badge
                                v-if="appSecretSource === 'database'"
                                tone="success"
                                >Guardada</Badge
                            >
                            <Badge
                                v-else-if="appSecretSource === 'env'"
                                tone="info"
                                >Desde .env</Badge
                            >
                            <Badge v-else tone="error">Falta</Badge>
                        </template>
                        <template #default="f">
                            <input
                                :id="f.id"
                                name="app_secret"
                                type="password"
                                autocomplete="off"
                                :placeholder="
                                    appSecretSource
                                        ? 'Vacío = conservar la actual'
                                        : 'Pega aquí la clave secreta'
                                "
                                :aria-invalid="f.invalid"
                                :aria-describedby="f.describedBy"
                                :class="inputClass"
                            />
                        </template>
                    </Field>
                </fieldset>

                <p class="text-xs text-ink-soft">
                    {{ text.where }}
                    <span
                        v-if="!callbackUrl.startsWith('https://')"
                        class="font-medium text-warning-ink"
                    >
                        {{ provider.label }} solo acepta HTTPS.</span
                    >
                </p>

                <div v-if="can('edit')">
                    <Button :loading="processing">Guardar</Button>
                </div>
            </Form>
        </Card>

        <Card :title="text.list">
            <template v-if="can('create')" #actions>
                <Button
                    type="button"
                    variant="secondary"
                    @click="openForm(null)"
                >
                    <Plus aria-hidden="true" /> Agregar {{ text.item }}
                </Button>
            </template>

            <p
                v-if="channels.length === 0"
                class="rounded-md border border-dashed px-4 py-8 text-center text-ink-soft"
            >
                Todavía no hay {{ text.list.toLowerCase() }} registrados.
            </p>

            <ul v-else class="divide-y rounded-md border">
                <li
                    v-for="channel in channels"
                    :key="channel.id"
                    class="flex flex-wrap items-center gap-3 px-4 py-3"
                >
                    <div class="min-w-0">
                        <p class="font-medium">
                            {{ channel.name || 'Sin etiqueta' }}
                            <span
                                v-if="channel.phone_number"
                                class="font-normal text-ink-soft"
                                >· {{ channel.phone_number }}</span
                            >
                        </p>
                        <code class="text-xs text-ink-soft">{{
                            channel.external_id
                        }}</code>
                    </div>
                    <span class="ml-auto flex flex-wrap items-center gap-2">
                        <Badge
                            :tone="
                                channel.has_access_token ? 'success' : 'error'
                            "
                        >
                            {{
                                channel.has_access_token
                                    ? 'Token guardado'
                                    : 'Sin token'
                            }}
                        </Badge>
                        <Badge
                            :tone="
                                channel.webhook_verified ? 'success' : 'warning'
                            "
                        >
                            {{
                                channel.webhook_verified
                                    ? 'Verificado'
                                    : 'Sin verificar'
                            }}
                        </Badge>
                        <Button
                            v-if="can('edit')"
                            type="button"
                            variant="text"
                            size="icon"
                            :aria-label="`Editar ${channel.name || channel.external_id}`"
                            @click="openForm(channel)"
                        >
                            <Pencil aria-hidden="true" />
                        </Button>
                        <Button
                            v-if="can('delete')"
                            type="button"
                            variant="text"
                            size="icon"
                            class="hover:bg-light-error hover:text-error-ink"
                            :aria-label="`Eliminar ${channel.name || channel.external_id}`"
                            @click="askDelete(channel)"
                        >
                            <Trash2 aria-hidden="true" />
                        </Button>
                    </span>
                </li>
            </ul>
        </Card>

        <Card title="Eventos recientes">
            <template #actions>
                <Button type="button" variant="secondary" @click="reload">
                    <RefreshCw aria-hidden="true" /> Actualizar
                </Button>
            </template>

            <p
                v-if="events.length === 0"
                class="rounded-md border border-dashed px-4 py-8 text-center text-ink-soft"
            >
                Aún no ha llegado nada de {{ provider.label }}.
            </p>

            <ul v-else class="divide-y">
                <li v-for="event in events" :key="event.id" class="py-2">
                    <details>
                        <summary
                            class="flex flex-wrap items-center gap-3 rounded-md px-2 py-1 hover:bg-surface-hover [&::-webkit-details-marker]:hidden"
                        >
                            <span
                                class="w-40 text-xs text-ink-soft tabular-nums"
                                >{{ formatDate(event.created_at) }}</span
                            >
                            <Badge :tone="event.success ? 'success' : 'error'">
                                {{
                                    eventLabels[event.event_type] ??
                                    event.event_type
                                }}
                            </Badge>
                            <span
                                v-if="
                                    event.event_type === 'meta_webhook_incoming'
                                "
                                class="text-xs text-ink-soft"
                            >
                                {{ event.processed ? 'Procesado' : 'En cola' }}
                            </span>
                            <span
                                v-if="event.error_message"
                                class="text-xs text-error-ink"
                                >{{ event.error_message }}</span
                            >
                        </summary>
                        <pre
                            class="mt-2 max-h-80 overflow-auto rounded-md bg-surface-muted p-3 text-xs"
                            >{{ JSON.stringify(event.payload, null, 2) }}</pre>
                    </details>
                </li>
            </ul>
        </Card>
    </div>

    <Modal
        v-model:open="formOpen"
        :title="editing ? `Editar ${text.item}` : `Agregar ${text.item}`"
    >
        <Form
            v-bind="
                editing
                    ? IntegrationController.updateChannel.form(editing.id)
                    : IntegrationController.storeChannel.form()
            "
            :options="{ preserveScroll: true }"
            class="grid gap-4"
            v-slot="{ errors, processing }"
            @success="formOpen = false"
        >
            <input v-if="!editing" type="hidden" name="type" :value="type" />
            <ChannelFields
                :type="type"
                :channel="editing ?? undefined"
                :errors="errors"
            />
            <div class="mt-2 flex justify-end gap-2">
                <Button type="button" variant="text" @click="formOpen = false">
                    Cancelar
                </Button>
                <Button :loading="processing">
                    {{ editing ? 'Guardar Cambios' : 'Agregar' }}
                </Button>
            </div>
        </Form>
    </Modal>

    <Modal
        v-model:open="deleteOpen"
        :title="`Eliminar ${text.item}`"
        :description="`Se borrará «${deleting?.name ?? deleting?.external_id}» y su token. No se puede deshacer.`"
    >
        <div class="flex justify-end gap-2">
            <Button type="button" variant="text" @click="deleteOpen = false">
                Cancelar
            </Button>
            <Button
                type="button"
                variant="danger"
                :loading="deleteForm.processing"
                @click="deleteChannel"
            >
                Eliminar
            </Button>
        </div>
    </Modal>
</template>
