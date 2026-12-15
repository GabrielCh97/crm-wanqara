<script setup lang="ts">
import { Link, router, useForm, usePage } from '@inertiajs/vue3';
import {
    ArrowLeft,
    ChevronDown,
    ChevronUp,
    Columns3,
    Pencil,
    Plus,
    RadioTower,
    Trash2,
    UsersRound,
} from '@lucide/vue';
import type { Component } from 'vue';
import { computed, ref } from 'vue';
import Badge from '@/components/Badge.vue';
import {
    InstagramIcon,
    MessengerIcon,
    TikTokIcon,
    WhatsAppIcon,
} from '@/components/BrandIcons';
import Button from '@/components/Button.vue';
import Card from '@/components/Card.vue';
import Field from '@/components/Field.vue';
import Modal from '@/components/Modal.vue';
import PageHeader from '@/components/PageHeader.vue';
import { channelLabels, inputClass, stageColors, stageTypes } from '@/lib/ui';
import { destroy, show, update } from '@/routes/pipelines';
import {
    destroy as destroyStage,
    reorder,
    store as storeStage,
    update as updateStage,
} from '@/routes/pipelines/stages';
import { index as rolesIndex } from '@/routes/roles';

type StageType = keyof typeof stageTypes;
type Stage = {
    id: number;
    name: string;
    color: string;
    type: StageType;
    leads_count: number;
};
type Channel = {
    id: number;
    type: keyof typeof channelLabels;
    name: string;
    pipeline_id: number | null;
    pipeline: string | null;
};

const props = defineProps<{
    pipeline: { id: number; name: string; is_default: boolean };
    stages: Stage[];
    channels: Channel[];
    colors: string[];
}>();

const page = usePage();
// Solo para la UI: cada ruta revisa el mismo permiso.
const can = (action: 'edit' | 'delete') =>
    page.props.auth.can[`pipeline_settings.${action}`] ?? false;
const errors = computed(() => page.props.errors as Record<string, string>);

const channelIcons: Record<string, Component> = {
    whatsapp: WhatsAppIcon,
    messenger: MessengerIcon,
    instagram: InstagramIcon,
    tiktok: TikTokIcon,
};
const typeTone = { open: 'neutral', won: 'success', lost: 'error' } as const;

// --- General, canales y agentes: un solo guardado ---
const form = useForm({
    name: props.pipeline.name,
    is_default: props.pipeline.is_default,
    channels: props.channels
        .filter((c) => c.pipeline_id === props.pipeline.id)
        .map((c) => c.id),
});

function save(): void {
    form.submit(update(props.pipeline.id), { preserveScroll: true });
}

// --- Columnas ---
const stageForm = useForm<{ name: string; color: string; type: StageType }>({
    name: '',
    color: 'neutral',
    type: 'open',
});
const editingStage = ref<Stage | null>(null);
const stageOpen = ref(false);

function openStage(stage: Stage | null): void {
    editingStage.value = stage;
    stageForm.clearErrors();
    stageForm.defaults({
        name: stage?.name ?? '',
        color: stage?.color ?? 'neutral',
        type: stage?.type ?? 'open',
    });
    stageForm.reset();
    stageOpen.value = true;
}

function submitStage(): void {
    const options = {
        preserveScroll: true,
        onSuccess: () => (stageOpen.value = false),
    };

    if (editingStage.value) {
        stageForm.submit(
            updateStage([props.pipeline.id, editingStage.value.id]),
            options,
        );
    } else {
        stageForm.submit(storeStage(props.pipeline.id), options);
    }
}

const reordering = ref(false);

function move(index: number, delta: -1 | 1): void {
    const ids = props.stages.map((s) => s.id);
    [ids[index], ids[index + delta]] = [ids[index + delta], ids[index]];
    reordering.value = true;
    router.put(
        reorder(props.pipeline.id).url,
        { stages: ids },
        { preserveScroll: true, onFinish: () => (reordering.value = false) },
    );
}

const deletingStage = ref<Stage | null>(null);
const deleteStageOpen = ref(false);
const deleteStageForm = useForm<{ move_to: number | null }>({ move_to: null });
const moveTargets = computed(() =>
    props.stages.filter((s) => s.id !== deletingStage.value?.id),
);

function confirmDeleteStage(stage: Stage): void {
    deletingStage.value = stage;
    deleteStageForm.clearErrors();
    deleteStageForm.move_to = stage.leads_count
        ? (props.stages.find((s) => s.id !== stage.id)?.id ?? null)
        : null;
    deleteStageOpen.value = true;
}

function destroyStageNow(): void {
    deleteStageForm.submit(
        destroyStage([props.pipeline.id, deletingStage.value!.id]),
        {
            preserveScroll: true,
            onSuccess: () => (deleteStageOpen.value = false),
        },
    );
}

// --- Eliminar pipeline ---
const deleteOpen = ref(false);
const deleteForm = useForm({});
</script>

<template>
    <PageHeader
        :title="`Configurar ${pipeline.name}`"
        description="Define las columnas y de qué canales entran los leads."
    >
        <Button :href="show(pipeline.id)" variant="text">
            <ArrowLeft aria-hidden="true" /> Volver al Tablero
        </Button>
    </PageHeader>

    <p
        v-if="errors.pipeline"
        class="mb-5 rounded-md bg-light-error px-4 py-3 font-medium text-error-ink"
        role="alert"
    >
        {{ errors.pipeline }}
    </p>

    <div class="grid gap-6 xl:grid-cols-[minmax(0,1fr)_minmax(0,1fr)]">
        <Card
            title="Columnas"
            description="Los leads nuevos entran en la primera columna abierta."
            :icon="Columns3"
            class="xl:row-span-2"
        >
            <template v-if="can('edit')" #actions>
                <Button
                    type="button"
                    variant="secondary"
                    @click="openStage(null)"
                >
                    <Plus aria-hidden="true" /> Agregar Columna
                </Button>
            </template>

            <ol class="-mx-6 -mb-6 divide-y border-t" :aria-busy="reordering">
                <li
                    v-for="(stage, i) in stages"
                    :key="stage.id"
                    class="flex items-center gap-3 px-6 py-3 hover:bg-surface-hover"
                >
                    <div v-if="can('edit')" class="flex flex-col">
                        <button
                            type="button"
                            class="flex size-6 items-center justify-center rounded text-ink-muted hover:bg-surface-selected hover:text-primary-500 disabled:invisible"
                            :disabled="i === 0 || reordering"
                            :aria-label="`Subir ${stage.name}`"
                            @click="move(i, -1)"
                        >
                            <ChevronUp class="size-4" aria-hidden="true" />
                        </button>
                        <button
                            type="button"
                            class="flex size-6 items-center justify-center rounded text-ink-muted hover:bg-surface-selected hover:text-primary-500 disabled:invisible"
                            :disabled="i === stages.length - 1 || reordering"
                            :aria-label="`Bajar ${stage.name}`"
                            @click="move(i, 1)"
                        >
                            <ChevronDown class="size-4" aria-hidden="true" />
                        </button>
                    </div>
                    <span
                        :class="[
                            'size-3 shrink-0 rounded-full',
                            stageColors[stage.color]?.dot,
                        ]"
                        aria-hidden="true"
                    />
                    <div class="min-w-0 flex-1">
                        <p class="truncate font-medium text-ink">
                            {{ stage.name }}
                        </p>
                        <p class="text-xs text-ink-soft tabular-nums">
                            {{ stage.leads_count }}
                            {{ stage.leads_count === 1 ? 'lead' : 'leads' }}
                        </p>
                    </div>
                    <Badge :tone="typeTone[stage.type]">{{
                        stageTypes[stage.type]
                    }}</Badge>
                    <div v-if="can('edit')" class="flex gap-1">
                        <Button
                            type="button"
                            variant="text"
                            size="icon"
                            :aria-label="`Editar la columna ${stage.name}`"
                            @click="openStage(stage)"
                        >
                            <Pencil aria-hidden="true" />
                        </Button>
                        <Button
                            type="button"
                            variant="text"
                            size="icon"
                            class="hover:bg-light-error hover:text-error-ink"
                            :aria-label="`Eliminar la columna ${stage.name}`"
                            @click="confirmDeleteStage(stage)"
                        >
                            <Trash2 aria-hidden="true" />
                        </Button>
                    </div>
                </li>
            </ol>
        </Card>

        <form class="contents" @submit.prevent="save">
            <Card title="General" description="Nombre y uso del pipeline.">
                <fieldset :disabled="!can('edit')" class="grid gap-4">
                    <Field
                        id="p-name"
                        label="Nombre"
                        required
                        :error="form.errors.name"
                        v-slot="f"
                    >
                        <input
                            :id="f.id"
                            v-model="form.name"
                            required
                            maxlength="100"
                            autocomplete="off"
                            :aria-invalid="f.invalid"
                            :aria-describedby="f.describedBy"
                            :class="inputClass"
                        />
                    </Field>
                    <label class="flex cursor-pointer items-start gap-3">
                        <input
                            v-model="form.is_default"
                            type="checkbox"
                            class="mt-0.5 size-4 accent-primary-500"
                            :disabled="pipeline.is_default"
                            aria-describedby="p-default-hint"
                        />
                        <span>
                            <span class="block font-medium text-ink"
                                >Pipeline predeterminado</span
                            >
                            <span
                                id="p-default-hint"
                                class="block text-xs text-ink-soft"
                                >{{
                                    pipeline.is_default
                                        ? 'Recibe los leads de canales sin pipeline. Para cambiarlo, marca otro como predeterminado.'
                                        : 'Recibe los leads de canales sin pipeline asignado.'
                                }}</span
                            >
                        </span>
                    </label>
                </fieldset>
            </Card>

            <Card
                title="Canales"
                description="Los leads de estos canales entran a este pipeline. Cada canal alimenta a un solo pipeline."
                :icon="RadioTower"
            >
                <p v-if="!channels.length" class="text-ink-soft">
                    Aún no hay canales conectados. Conéctalos en Integraciones.
                </p>
                <fieldset
                    v-else
                    :disabled="!can('edit')"
                    class="-mx-6 -my-6 divide-y"
                >
                    <legend class="sr-only">Canales</legend>
                    <label
                        v-for="c in channels"
                        :key="c.id"
                        class="flex cursor-pointer items-center gap-3 px-6 py-3 hover:bg-surface-hover"
                    >
                        <input
                            v-model="form.channels"
                            type="checkbox"
                            :value="c.id"
                            class="size-4 accent-primary-500"
                        />
                        <component
                            :is="channelIcons[c.type]"
                            class="size-5 shrink-0 text-ink-soft"
                            aria-hidden="true"
                        />
                        <span class="min-w-0 flex-1">
                            <span class="block truncate font-medium text-ink">{{
                                c.name
                            }}</span>
                            <span class="block text-xs text-ink-soft">
                                {{ channelLabels[c.type] }}
                                <template
                                    v-if="
                                        c.pipeline_id &&
                                        c.pipeline_id !== pipeline.id
                                    "
                                >
                                    · Ahora en {{ c.pipeline }}; se moverá aquí
                                    si lo marcas
                                </template>
                            </span>
                        </span>
                    </label>
                </fieldset>
            </Card>

            <div
                class="flex items-start gap-3 rounded-md bg-light-info px-4 py-3 text-sm text-ink"
            >
                <UsersRound
                    class="mt-0.5 size-5 shrink-0 text-info"
                    aria-hidden="true"
                />
                <p>
                    Quién ve este pipeline se define por rol en
                    <Link
                        :href="rolesIndex()"
                        class="font-medium text-primary-500 underline-offset-2 hover:underline"
                        >Roles y Permisos</Link
                    >. Quien puede ver todos los leads lo ve siempre.
                </p>
            </div>

            <div
                v-if="can('edit') || can('delete')"
                class="flex items-center gap-2 xl:col-start-2"
            >
                <Button
                    v-if="can('delete') && !pipeline.is_default"
                    type="button"
                    variant="danger-soft"
                    @click="deleteOpen = true"
                >
                    <Trash2 aria-hidden="true" /> Eliminar Pipeline
                </Button>
                <Button
                    v-if="can('edit')"
                    class="ml-auto"
                    :loading="form.processing"
                >
                    Guardar Cambios
                </Button>
            </div>
        </form>
    </div>

    <Modal
        v-model:open="stageOpen"
        :title="editingStage ? 'Editar Columna' : 'Nueva Columna'"
    >
        <form class="grid gap-4" @submit.prevent="submitStage">
            <Field
                id="s-name"
                label="Nombre"
                required
                :error="stageForm.errors.name"
                v-slot="f"
            >
                <input
                    :id="f.id"
                    v-model="stageForm.name"
                    v-focus
                    required
                    maxlength="100"
                    autocomplete="off"
                    placeholder="Ej. Cotización enviada"
                    :aria-invalid="f.invalid"
                    :aria-describedby="f.describedBy"
                    :class="inputClass"
                />
            </Field>
            <fieldset class="grid gap-1.5">
                <legend class="mb-1.5 text-[13px] font-medium">Color</legend>
                <div class="flex flex-wrap gap-2">
                    <label
                        v-for="color in colors"
                        :key="color"
                        class="flex h-9 cursor-pointer items-center gap-2 rounded-md border px-3 text-sm has-[:checked]:border-primary-500 has-[:checked]:bg-surface-selected has-[:focus-visible]:ring-3 has-[:focus-visible]:ring-primary-100"
                    >
                        <input
                            v-model="stageForm.color"
                            type="radio"
                            name="stage-color"
                            :value="color"
                            class="sr-only"
                        />
                        <span
                            :class="[
                                'size-3 rounded-full',
                                stageColors[color]?.dot,
                            ]"
                            aria-hidden="true"
                        />
                        {{ stageColors[color]?.label ?? color }}
                    </label>
                </div>
            </fieldset>
            <Field
                id="s-type"
                label="Tipo"
                :error="stageForm.errors.type"
                hint="Ganado y Perdido cierran el lead; sirven para medir resultados."
                v-slot="f"
            >
                <select
                    :id="f.id"
                    v-model="stageForm.type"
                    :aria-invalid="f.invalid"
                    :aria-describedby="f.describedBy"
                    :class="inputClass"
                >
                    <option
                        v-for="(label, type) in stageTypes"
                        :key="type"
                        :value="type"
                    >
                        {{ label }}
                    </option>
                </select>
            </Field>
            <div class="mt-2 flex justify-end gap-2">
                <Button type="button" variant="text" @click="stageOpen = false">
                    Cancelar
                </Button>
                <Button :loading="stageForm.processing">
                    {{ editingStage ? 'Guardar Cambios' : 'Crear Columna' }}
                </Button>
            </div>
        </form>
    </Modal>

    <Modal
        v-model:open="deleteStageOpen"
        title="Eliminar Columna"
        :description="`Se eliminará la columna «${deletingStage?.name ?? ''}».`"
    >
        <form class="grid gap-4" @submit.prevent="destroyStageNow">
            <Field
                v-if="deletingStage?.leads_count"
                id="s-move"
                :label="`Mover sus ${deletingStage.leads_count} leads a`"
                required
                :error="deleteStageForm.errors.move_to"
                v-slot="f"
            >
                <select
                    :id="f.id"
                    v-model="deleteStageForm.move_to"
                    required
                    :aria-invalid="f.invalid"
                    :aria-describedby="f.describedBy"
                    :class="inputClass"
                >
                    <option v-for="s in moveTargets" :key="s.id" :value="s.id">
                        {{ s.name }}
                    </option>
                </select>
            </Field>
            <p
                v-if="errors.stage"
                class="text-sm font-medium text-error-ink"
                role="alert"
            >
                {{ errors.stage }}
            </p>
            <div class="flex justify-end gap-2">
                <Button
                    type="button"
                    variant="text"
                    @click="deleteStageOpen = false"
                >
                    Cancelar
                </Button>
                <Button variant="danger" :loading="deleteStageForm.processing">
                    Eliminar
                </Button>
            </div>
        </form>
    </Modal>

    <Modal
        v-model:open="deleteOpen"
        title="Eliminar Pipeline"
        :description="`Se eliminará «${pipeline.name}» con sus columnas. Solo es posible si no tiene leads.`"
    >
        <div class="flex justify-end gap-2">
            <Button type="button" variant="text" @click="deleteOpen = false">
                Cancelar
            </Button>
            <Button
                type="button"
                variant="danger"
                :loading="deleteForm.processing"
                @click="
                    deleteForm.submit(destroy(pipeline.id), {
                        onFinish: () => (deleteOpen = false),
                    })
                "
            >
                Eliminar
            </Button>
        </div>
    </Modal>
</template>
