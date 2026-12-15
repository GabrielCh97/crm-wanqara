<script setup lang="ts">
import { router, useForm, usePage } from '@inertiajs/vue3';
import {
    Pencil,
    Phone,
    Plus,
    Settings,
    SquareKanban,
    Trash2,
} from '@lucide/vue';
import { computed, ref } from 'vue';
import { channelIcons } from '@/components/BrandIcons';
import Button from '@/components/Button.vue';
import Card from '@/components/Card.vue';
import Field from '@/components/Field.vue';
import Modal from '@/components/Modal.vue';
import PageHeader from '@/components/PageHeader.vue';
import { channelLabels, initials, inputClass, stageColors } from '@/lib/ui';
import { show as chat } from '@/routes/chat';
import { destroy, store, update } from '@/routes/leads';
import { edit as settings, store as storePipeline } from '@/routes/pipelines';

type Lead = {
    id: number;
    name: string | null;
    phone: string | null;
    pipeline_stage_id: number;
    assigned_to: number | null;
    assignee: string | null;
    channel: keyof typeof channelLabels | null;
};
type Stage = {
    id: number;
    name: string;
    color: string;
    type: 'open' | 'won' | 'lost';
    leads: Lead[];
};
type Option = { id: number; name: string };

const props = defineProps<{
    pipelines: Option[];
    pipeline: Option | null;
    stages: Stage[];
    assignees: Option[];
}>();

const page = usePage();
// Solo para la UI: el servidor revisa los mismos permisos y la LeadPolicy.
const can = (
    permission:
        | 'leads.create'
        | 'leads.edit'
        | 'leads.delete'
        | 'pipeline_settings.view'
        | 'pipeline_settings.create',
) => page.props.auth.can[permission] ?? false;

// Messenger, Instagram y TikTok no envían nombre ni teléfono en el webhook.
const leadLabel = (lead: Lead) =>
    lead.name ||
    lead.phone ||
    (lead.channel
        ? `Contacto de ${channelLabels[lead.channel]}`
        : 'Sin nombre');
const total = computed(() =>
    props.stages.reduce((sum, s) => sum + s.leads.length, 0),
);

// Los leads con canal abren su chat; los manuales, el formulario.
function openLead(lead: Lead): void {
    if (lead.channel) {
        router.visit(chat(lead.id));
    } else {
        openForm(lead);
    }
}

// --- Arrastrar entre columnas (el modal ofrece la misma acción con teclado) ---
const dragging = ref<Lead | null>(null);
const overStage = ref<number | null>(null);
const moving = ref<number | null>(null);

function drop(stage: Stage): void {
    const lead = dragging.value;
    dragging.value = null;
    overStage.value = null;

    if (!lead || lead.pipeline_stage_id === stage.id) {
        return;
    }

    moving.value = lead.id;
    router.patch(
        update(lead.id).url,
        { pipeline_stage_id: stage.id },
        { preserveScroll: true, onFinish: () => (moving.value = null) },
    );
}

// --- Crear / editar ---
const form = useForm<{
    name: string;
    phone: string;
    pipeline_stage_id: number | null;
    assigned_to: number | null;
}>({ name: '', phone: '', pipeline_stage_id: null, assigned_to: null });
const editing = ref<Lead | null>(null);
const formOpen = ref(false);
const readOnly = computed(() => editing.value !== null && !can('leads.edit'));

function openForm(lead: Lead | null, stage?: Stage): void {
    editing.value = lead;
    form.clearErrors();
    form.defaults({
        name: lead?.name ?? '',
        phone: lead?.phone ?? '',
        pipeline_stage_id:
            lead?.pipeline_stage_id ??
            stage?.id ??
            props.stages.find((s) => s.type === 'open')?.id ??
            null,
        assigned_to: lead ? lead.assigned_to : page.props.auth.user.id,
    });
    form.reset();
    formOpen.value = true;
}

function submit(): void {
    const options = {
        preserveScroll: true,
        onSuccess: () => (formOpen.value = false),
    };

    if (editing.value) {
        form.submit(update(editing.value.id), options);
    } else {
        form.submit(store(), options);
    }
}

// --- Eliminar ---
const deleting = ref<Lead | null>(null);
const deleteOpen = ref(false);
const deleteForm = useForm({});

function confirmDelete(): void {
    deleting.value = editing.value;
    formOpen.value = false;
    deleteOpen.value = true;
}

function destroyLead(): void {
    deleteForm.submit(destroy(deleting.value!.id), {
        preserveScroll: true,
        onFinish: () => (deleteOpen.value = false),
    });
}

// --- Nuevo pipeline ---
const pipelineForm = useForm({ name: '' });
const pipelineOpen = ref(false);

function openPipelineForm(): void {
    pipelineForm.reset();
    pipelineForm.clearErrors();
    pipelineOpen.value = true;
}
</script>

<template>
    <PageHeader
        title="Pipelines"
        :description="
            pipeline
                ? `${total} ${total === 1 ? 'lead' : 'leads'} en ${pipeline.name}`
                : undefined
        "
    >
        <Button
            v-if="pipeline && can('pipeline_settings.view')"
            :href="settings(pipeline.id)"
            variant="text"
        >
            <Settings aria-hidden="true" /> Configurar
        </Button>
        <Button
            v-if="can('pipeline_settings.create')"
            type="button"
            variant="secondary"
            @click="openPipelineForm"
        >
            <Plus aria-hidden="true" /> Nuevo Pipeline
        </Button>
        <Button
            v-if="pipeline && can('leads.create')"
            type="button"
            @click="openForm(null)"
        >
            <Plus aria-hidden="true" /> Nuevo Lead
        </Button>
    </PageHeader>

    <Card v-if="!pipeline">
        <div class="flex flex-col items-center gap-3 py-10 text-center">
            <span
                class="flex size-12 items-center justify-center rounded-full bg-surface-selected text-primary-500"
                aria-hidden="true"
            >
                <SquareKanban class="size-6" />
            </span>
            <p class="font-medium text-ink">Aún no tienes pipelines</p>
            <p class="max-w-sm text-ink-soft">
                Pide a un administrador que te agregue como agente de un
                pipeline para ver sus leads.
            </p>
        </div>
    </Card>

    <div
        v-else
        class="-mx-4 flex snap-x gap-4 overflow-x-auto px-4 pb-4 sm:-mx-6 sm:px-6"
    >
        <section
            v-for="stage in stages"
            :key="stage.id"
            :aria-labelledby="`stage-${stage.id}`"
            :class="[
                'flex max-h-[calc(100svh-13rem)] w-72 shrink-0 snap-start flex-col rounded-md bg-surface-muted transition-shadow',
                overStage === stage.id && 'ring-2 ring-primary-500',
            ]"
            @dragover.prevent="overStage = stage.id"
            @dragleave="overStage = overStage === stage.id ? null : overStage"
            @drop.prevent="drop(stage)"
        >
            <header class="flex items-center gap-2 px-3 pt-3 pb-2">
                <span
                    :class="[
                        'size-2.5 shrink-0 rounded-full',
                        stageColors[stage.color]?.dot,
                    ]"
                    aria-hidden="true"
                />
                <h2
                    :id="`stage-${stage.id}`"
                    class="min-w-0 flex-1 truncate text-sm font-semibold text-ink"
                >
                    {{ stage.name }}
                </h2>
                <span
                    class="rounded-full bg-white px-2 py-0.5 text-xs font-medium text-ink-soft tabular-nums"
                    :aria-label="`${stage.leads.length} leads`"
                    >{{ stage.leads.length }}</span
                >
            </header>

            <ul
                class="flex min-h-16 flex-1 flex-col gap-2 overflow-y-auto px-2 pb-2"
            >
                <li
                    v-for="lead in stage.leads"
                    :key="lead.id"
                    class="group relative"
                >
                    <button
                        type="button"
                        :draggable="can('leads.edit')"
                        :class="[
                            'w-full rounded-md bg-white p-3 text-left shadow-card transition-[box-shadow,opacity] duration-200 hover:shadow-md focus-visible:ring-3 focus-visible:ring-primary-100 focus-visible:outline-none',
                            can('leads.edit') &&
                                'cursor-grab active:cursor-grabbing',
                            (moving === lead.id || dragging?.id === lead.id) &&
                                'opacity-50',
                        ]"
                        :aria-label="`${leadLabel(lead)}${lead.assignee ? `, asignado a ${lead.assignee}` : ', sin asignar'}`"
                        @click="openLead(lead)"
                        @dragstart="dragging = lead"
                        @dragend="dragging = null"
                    >
                        <span class="flex items-start gap-2">
                            <span
                                class="min-w-0 flex-1 truncate font-medium text-ink"
                                >{{ leadLabel(lead) }}</span
                            >
                            <component
                                :is="channelIcons[lead.channel]"
                                v-if="lead.channel"
                                class="size-4 shrink-0 text-ink-muted"
                                :aria-label="channelLabels[lead.channel]"
                            />
                        </span>
                        <span class="mt-2 flex items-center gap-2">
                            <span
                                v-if="lead.phone && lead.name"
                                class="flex min-w-0 flex-1 items-center gap-1 truncate text-xs text-ink-soft"
                            >
                                <Phone
                                    class="size-3.5 shrink-0"
                                    aria-hidden="true"
                                />
                                {{ lead.phone }}
                            </span>
                            <span v-else class="flex-1" />
                            <span
                                v-if="lead.assignee"
                                class="flex size-6 shrink-0 items-center justify-center rounded-full bg-surface-selected text-[10px] font-semibold text-primary-500"
                                :title="lead.assignee"
                                aria-hidden="true"
                                >{{ initials(lead.assignee) }}</span
                            >
                        </span>
                    </button>
                    <button
                        v-if="lead.channel"
                        type="button"
                        class="absolute right-10 bottom-1.5 flex size-8 items-center justify-center rounded-md text-ink-muted opacity-0 group-hover:opacity-100 hover:bg-surface-muted hover:text-ink focus-visible:opacity-100 focus-visible:ring-3 focus-visible:ring-primary-100 focus-visible:outline-none"
                        :aria-label="`Editar ${leadLabel(lead)}`"
                        @click="openForm(lead)"
                    >
                        <Pencil class="size-4" aria-hidden="true" />
                    </button>
                </li>
                <li
                    v-if="!stage.leads.length"
                    class="rounded-md border border-dashed border-line-input px-3 py-6 text-center text-xs text-ink-soft"
                >
                    {{
                        can('leads.edit') ? 'Arrastra leads aquí' : 'Sin leads'
                    }}
                </li>
            </ul>

            <button
                v-if="can('leads.create')"
                type="button"
                class="mx-2 mb-2 flex h-9 items-center gap-1.5 rounded-md px-2 text-sm font-medium text-primary-500 hover:bg-surface-selected"
                @click="openForm(null, stage)"
            >
                <Plus class="size-4" aria-hidden="true" /> Agregar Lead
            </button>
        </section>
    </div>

    <Modal
        v-model:open="formOpen"
        :title="editing ? (readOnly ? 'Lead' : 'Editar Lead') : 'Nuevo Lead'"
    >
        <form class="grid gap-4" @submit.prevent="submit">
            <fieldset :disabled="readOnly" class="grid gap-4">
                <Field
                    id="l-name"
                    label="Nombre"
                    :error="form.errors.name"
                    v-slot="f"
                >
                    <input
                        :id="f.id"
                        v-model="form.name"
                        v-focus
                        maxlength="255"
                        autocomplete="off"
                        placeholder="Ej. María Pérez"
                        :aria-invalid="f.invalid"
                        :aria-describedby="f.describedBy"
                        :class="inputClass"
                    />
                </Field>
                <Field
                    id="l-phone"
                    label="Teléfono"
                    :error="form.errors.phone"
                    hint="Escribe al menos el nombre o el teléfono."
                    v-slot="f"
                >
                    <input
                        :id="f.id"
                        v-model="form.phone"
                        type="tel"
                        maxlength="30"
                        autocomplete="off"
                        placeholder="Ej. 0991234567"
                        :aria-invalid="f.invalid"
                        :aria-describedby="f.describedBy"
                        :class="inputClass"
                    />
                </Field>
                <div class="grid gap-4 sm:grid-cols-2">
                    <Field
                        id="l-stage"
                        label="Columna"
                        :error="form.errors.pipeline_stage_id"
                        v-slot="f"
                    >
                        <select
                            :id="f.id"
                            v-model="form.pipeline_stage_id"
                            :aria-invalid="f.invalid"
                            :aria-describedby="f.describedBy"
                            :class="inputClass"
                        >
                            <option
                                v-for="s in stages"
                                :key="s.id"
                                :value="s.id"
                            >
                                {{ s.name }}
                            </option>
                        </select>
                    </Field>
                    <Field
                        id="l-assignee"
                        label="Responsable"
                        :error="form.errors.assigned_to"
                        v-slot="f"
                    >
                        <select
                            :id="f.id"
                            v-model="form.assigned_to"
                            :aria-invalid="f.invalid"
                            :aria-describedby="f.describedBy"
                            :class="inputClass"
                        >
                            <option :value="null">Sin asignar</option>
                            <option
                                v-for="a in assignees"
                                :key="a.id"
                                :value="a.id"
                            >
                                {{ a.name }}
                            </option>
                        </select>
                    </Field>
                </div>
            </fieldset>

            <div class="mt-2 flex items-center gap-2">
                <Button
                    v-if="editing && can('leads.delete')"
                    type="button"
                    variant="danger-soft"
                    @click="confirmDelete"
                >
                    <Trash2 aria-hidden="true" /> Eliminar
                </Button>
                <Button
                    type="button"
                    variant="text"
                    class="ml-auto"
                    @click="formOpen = false"
                >
                    {{ readOnly ? 'Cerrar' : 'Cancelar' }}
                </Button>
                <Button v-if="!readOnly" :loading="form.processing">
                    {{ editing ? 'Guardar Cambios' : 'Crear Lead' }}
                </Button>
            </div>
        </form>
    </Modal>

    <Modal
        v-model:open="deleteOpen"
        title="Eliminar Lead"
        :description="`Se eliminará «${deleting ? leadLabel(deleting) : ''}». Esta acción no se puede deshacer.`"
    >
        <div class="flex justify-end gap-2">
            <Button type="button" variant="text" @click="deleteOpen = false">
                Cancelar
            </Button>
            <Button
                type="button"
                variant="danger"
                :loading="deleteForm.processing"
                @click="destroyLead"
            >
                Eliminar
            </Button>
        </div>
    </Modal>

    <Modal v-model:open="pipelineOpen" title="Nuevo Pipeline">
        <form
            class="grid gap-4"
            @submit.prevent="pipelineForm.submit(storePipeline())"
        >
            <Field
                id="p-name"
                label="Nombre"
                required
                :error="pipelineForm.errors.name"
                hint="Se crea con las columnas Nuevo, Ganado y Perdido; luego puedes cambiarlas."
                v-slot="f"
            >
                <input
                    :id="f.id"
                    v-model="pipelineForm.name"
                    v-focus
                    required
                    maxlength="100"
                    autocomplete="off"
                    placeholder="Ej. Soporte"
                    :aria-invalid="f.invalid"
                    :aria-describedby="f.describedBy"
                    :class="inputClass"
                />
            </Field>
            <div class="mt-2 flex justify-end gap-2">
                <Button
                    type="button"
                    variant="text"
                    @click="pipelineOpen = false"
                >
                    Cancelar
                </Button>
                <Button :loading="pipelineForm.processing"
                    >Crear Pipeline</Button
                >
            </div>
        </form>
    </Modal>
</template>
