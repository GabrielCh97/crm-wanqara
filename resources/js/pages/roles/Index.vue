<script setup lang="ts">
import { useForm, usePage } from '@inertiajs/vue3';
import { Pencil, Plus, Trash2 } from '@lucide/vue';
import { computed, ref } from 'vue';
import Badge from '@/components/Badge.vue';
import Button from '@/components/Button.vue';
import Card from '@/components/Card.vue';
import Field from '@/components/Field.vue';
import Modal from '@/components/Modal.vue';
import PageHeader from '@/components/PageHeader.vue';
import { inputClass, roleLabels } from '@/lib/ui';
import { destroy, store, update } from '@/routes/roles';

type Role = {
    id: number;
    name: string;
    permissions: string[];
    users_count: number;
};

const props = defineProps<{
    roles: Role[];
    // clave => etiqueta; un permiso es "<módulo>.<acción>".
    modules: Record<string, string>;
    actions: Record<string, string>;
    // Permiso => etiqueta; sin ninguno, el rol solo ve sus leads asignados.
    leadScopes: Record<string, string>;
    // "pipelines.{id}" => nombre del pipeline que ese permiso deja ver.
    pipelines: Record<string, string>;
}>();

const page = usePage();
// Solo para la UI: cada ruta revisa el mismo permiso.
const can = (action: 'create' | 'edit' | 'delete') =>
    page.props.auth.can[`roles.${action}`] ?? false;

/** "Usuarios: Ver, Crear" for each module the role has something in. */
function summary(permissions: string[]): string[] {
    return Object.entries(props.modules)
        .flatMap(([module, moduleLabel]) => {
            const granted = Object.entries(props.actions)
                .filter(([action]) =>
                    permissions.includes(`${module}.${action}`),
                )
                .map(([, actionLabel]) => actionLabel);

            return granted.length
                ? [`${moduleLabel}: ${granted.join(', ')}`]
                : [];
        })
        .concat(
            Object.entries(props.leadScopes)
                .filter(([name]) => permissions.includes(name))
                .map(([, scopeLabel]) => scopeLabel),
        )
        .concat(pipelineSummary(permissions));
}

function pipelineSummary(permissions: string[]): string[] {
    const names = Object.entries(props.pipelines)
        .filter(([permission]) => permissions.includes(permission))
        .map(([, name]) => name);

    return names.length ? [`Pipelines: ${names.join(', ')}`] : [];
}

const leadScope = computed(
    () =>
        Object.keys(props.leadScopes).find((p) =>
            form.permissions.includes(p),
        ) ?? '',
);

const scopeOptions = computed(() => [
    ['', 'Solo los leads asignados a él'],
    ...Object.entries(props.leadScopes),
]);

// Un solo alcance a la vez; cualquiera implica "leads.view".
function setLeadScope(scope: string): void {
    const next = form.permissions.filter((p) => !(p in props.leadScopes));

    if (scope) {
        next.push(scope, 'leads.view');
    }

    form.permissions = [...new Set(next)];
}

function togglePermission(name: string, on: boolean): void {
    form.permissions = on
        ? [...new Set([...form.permissions, name])]
        : form.permissions.filter((p) => p !== name);
}

// Los errores de destroy() llegan como prop compartida.
const deleteError = computed(
    () => (page.props.errors as Record<string, string>).role,
);

const label = (name: string) => roleLabels[name] ?? name;

const form = useForm<{ name: string; permissions: string[] }>({
    name: '',
    permissions: [],
});
const editing = ref<Role | null>(null);
const formOpen = ref(false);

function openForm(role: Role | null): void {
    editing.value = role;
    form.clearErrors();
    form.defaults({
        name: role?.name ?? '',
        permissions: [...(role?.permissions ?? [])],
    });
    form.reset();
    formOpen.value = true;
}

// Crear/editar/borrar requieren "view": marcarlos lo marca y quitar "view" limpia la fila.
function toggle(module: string, action: string, on: boolean): void {
    const name = `${module}.${action}`;
    let next = form.permissions.filter((p) => p !== name);

    if (on) {
        next.push(name, `${module}.view`);
    } else if (action === 'view') {
        next = next.filter((p) => !p.startsWith(`${module}.`));
    }

    form.permissions = [...new Set(next)];
}

function submit(): void {
    const options = { onSuccess: () => (formOpen.value = false) };

    if (editing.value) {
        form.submit(update(editing.value.id), options);
    } else {
        form.submit(store(), options);
    }
}

const deleting = ref<Role | null>(null);
const deleteOpen = ref(false);
const deleteForm = useForm({});

function confirmDelete(role: Role): void {
    deleting.value = role;
    deleteOpen.value = true;
}

function destroyRole(): void {
    deleteForm.submit(destroy(deleting.value!.id), {
        preserveScroll: true,
        onFinish: () => (deleteOpen.value = false),
    });
}
</script>

<template>
    <PageHeader
        title="Roles y Permisos"
        description="Cada rol agrupa lo que pueden hacer las personas que lo tienen."
    >
        <Button v-if="can('create')" type="button" @click="openForm(null)">
            <Plus aria-hidden="true" /> Nuevo Rol
        </Button>
    </PageHeader>

    <p
        v-if="deleteError"
        class="mb-5 rounded-md bg-light-error px-4 py-3 font-medium text-error-ink"
        role="alert"
    >
        {{ deleteError }}
    </p>

    <Card>
        <div class="-m-6 overflow-x-auto">
            <table class="w-full min-w-[640px] text-left">
                <thead
                    class="bg-surface-table-header text-xs font-semibold text-ink-soft"
                >
                    <tr>
                        <th scope="col" class="px-6 py-3">Rol</th>
                        <th scope="col" class="px-4 py-3">Permisos</th>
                        <th scope="col" class="px-4 py-3">Usuarios</th>
                        <th scope="col" class="px-6 py-3">
                            <span class="sr-only">Acciones</span>
                        </th>
                    </tr>
                </thead>
                <tbody class="divide-y">
                    <tr
                        v-for="role in roles"
                        :key="role.id"
                        class="hover:bg-surface-hover"
                    >
                        <td class="px-6 py-3 font-medium">
                            {{ label(role.name) }}
                        </td>
                        <td class="px-4 py-3">
                            <div class="flex flex-wrap gap-1.5">
                                <Badge
                                    v-if="role.name === 'admin'"
                                    tone="primary"
                                    >Acceso total</Badge
                                >
                                <template v-else>
                                    <Badge
                                        v-for="line in summary(
                                            role.permissions,
                                        )"
                                        :key="line"
                                        tone="neutral"
                                        >{{ line }}</Badge
                                    >
                                    <span
                                        v-if="!role.permissions.length"
                                        class="text-xs text-ink-soft"
                                        >Sin permisos</span
                                    >
                                </template>
                            </div>
                        </td>
                        <td class="px-4 py-3 text-ink-soft tabular-nums">
                            {{ role.users_count }}
                        </td>
                        <td class="px-6 py-3">
                            <div
                                v-if="role.name !== 'admin'"
                                class="flex justify-end gap-1"
                            >
                                <Button
                                    v-if="can('edit')"
                                    type="button"
                                    variant="text"
                                    size="icon"
                                    :aria-label="`Editar el rol ${label(role.name)}`"
                                    @click="openForm(role)"
                                >
                                    <Pencil aria-hidden="true" />
                                </Button>
                                <Button
                                    v-if="can('delete')"
                                    type="button"
                                    variant="text"
                                    size="icon"
                                    class="hover:bg-light-error hover:text-error-ink"
                                    :aria-label="`Eliminar el rol ${label(role.name)}`"
                                    @click="confirmDelete(role)"
                                >
                                    <Trash2 aria-hidden="true" />
                                </Button>
                            </div>
                        </td>
                    </tr>
                </tbody>
            </table>
        </div>
    </Card>

    <Modal
        v-model:open="formOpen"
        :title="editing ? 'Editar Rol' : 'Nuevo Rol'"
    >
        <form class="grid gap-4" @submit.prevent="submit">
            <Field
                id="r-name"
                label="Nombre"
                required
                :error="form.errors.name"
                v-slot="f"
            >
                <input
                    :id="f.id"
                    v-model="form.name"
                    v-focus
                    required
                    maxlength="50"
                    autocomplete="off"
                    placeholder="Ej. supervisor"
                    :aria-invalid="f.invalid"
                    :aria-describedby="f.describedBy"
                    :class="inputClass"
                />
            </Field>

            <fieldset class="grid gap-2">
                <legend class="mb-1.5 text-[13px] font-medium">Permisos</legend>
                <div class="overflow-x-auto rounded-md border">
                    <table class="w-full text-left">
                        <thead
                            class="bg-surface-table-header text-xs font-semibold text-ink-soft"
                        >
                            <tr>
                                <th scope="col" class="px-3 py-2">Menú</th>
                                <th
                                    v-for="(actionLabel, action) in actions"
                                    :key="action"
                                    scope="col"
                                    class="px-2 py-2 text-center"
                                >
                                    {{ actionLabel }}
                                </th>
                            </tr>
                        </thead>
                        <tbody class="divide-y">
                            <tr
                                v-for="(moduleLabel, module) in modules"
                                :key="module"
                            >
                                <th scope="row" class="px-3 py-2 font-medium">
                                    {{ moduleLabel }}
                                </th>
                                <td
                                    v-for="(actionLabel, action) in actions"
                                    :key="action"
                                    class="px-2 py-2 text-center"
                                >
                                    <input
                                        type="checkbox"
                                        :checked="
                                            form.permissions.includes(
                                                `${module}.${action}`,
                                            )
                                        "
                                        :aria-label="`${actionLabel} en ${moduleLabel}`"
                                        class="size-4 cursor-pointer accent-primary-500"
                                        @change="
                                            toggle(
                                                module,
                                                action,
                                                (
                                                    $event.target as HTMLInputElement
                                                ).checked,
                                            )
                                        "
                                    />
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>
                <fieldset
                    class="mt-2 grid gap-1.5"
                    :disabled="!form.permissions.includes('leads.view')"
                >
                    <legend class="mb-1 text-[13px] font-medium">
                        ¿Qué leads puede ver?
                    </legend>
                    <label
                        v-for="[scope, scopeLabel] in scopeOptions"
                        :key="scope"
                        class="flex cursor-pointer items-center gap-2 text-sm has-[:disabled]:cursor-not-allowed has-[:disabled]:text-ink-soft"
                    >
                        <input
                            type="radio"
                            name="lead-scope"
                            :value="scope"
                            :checked="leadScope === scope"
                            class="size-4 accent-primary-500"
                            @change="setLeadScope(scope)"
                        />
                        {{ scopeLabel }}
                    </label>
                </fieldset>
                <fieldset
                    v-if="Object.keys(pipelines).length"
                    class="mt-2 grid gap-1.5"
                    :disabled="
                        !form.permissions.includes('leads.view') ||
                        leadScope === 'leads.view_all'
                    "
                >
                    <legend class="mb-1 text-[13px] font-medium">
                        ¿Qué pipelines puede ver?
                    </legend>
                    <p
                        v-if="leadScope === 'leads.view_all'"
                        class="text-xs text-ink-soft"
                    >
                        Ve todos los pipelines porque puede ver todos los leads.
                    </p>
                    <label
                        v-for="(pipelineName, permission) in pipelines"
                        :key="permission"
                        class="flex cursor-pointer items-center gap-2 text-sm has-[:disabled]:cursor-not-allowed has-[:disabled]:text-ink-soft"
                    >
                        <input
                            type="checkbox"
                            :checked="form.permissions.includes(permission)"
                            class="size-4 accent-primary-500"
                            @change="
                                togglePermission(
                                    permission,
                                    ($event.target as HTMLInputElement).checked,
                                )
                            "
                        />
                        {{ pipelineName }}
                    </label>
                </fieldset>
                <p
                    v-if="form.errors.permissions"
                    class="text-xs font-medium text-error-ink"
                    role="alert"
                >
                    {{ form.errors.permissions }}
                </p>
            </fieldset>

            <div class="mt-2 flex justify-end gap-2">
                <Button type="button" variant="text" @click="formOpen = false">
                    Cancelar
                </Button>
                <Button :loading="form.processing">
                    {{ editing ? 'Guardar Cambios' : 'Crear Rol' }}
                </Button>
            </div>
        </form>
    </Modal>

    <Modal
        v-model:open="deleteOpen"
        title="Eliminar Rol"
        :description="`Se eliminará el rol «${deleting ? label(deleting.name) : ''}». Esta acción no se puede deshacer.`"
    >
        <div class="flex justify-end gap-2">
            <Button type="button" variant="text" @click="deleteOpen = false">
                Cancelar
            </Button>
            <Button
                type="button"
                variant="danger"
                :loading="deleteForm.processing"
                @click="destroyRole"
            >
                Eliminar
            </Button>
        </div>
    </Modal>
</template>
