<script setup lang="ts">
import { useForm, usePage } from '@inertiajs/vue3';
import { Pencil, Plus, ShieldCheck, Trash2 } from '@lucide/vue';
import { ref } from 'vue';
import Badge from '@/components/Badge.vue';
import Button from '@/components/Button.vue';
import Card from '@/components/Card.vue';
import Field from '@/components/Field.vue';
import Modal from '@/components/Modal.vue';
import PageHeader from '@/components/PageHeader.vue';
import PasswordInput from '@/components/PasswordInput.vue';
import { initials, inputClass, roleLabels } from '@/lib/ui';
import { destroy, store, update } from '@/routes/users';

type Row = {
    id: number;
    name: string;
    email: string;
    role: string | null;
    two_factor: boolean;
    created_at: string | null;
};

const props = defineProps<{ users: Row[]; roles: string[] }>();
const page = usePage();
const me = page.props.auth.user.id;
// UI hints only: each route is guarded by the same permission.
const can = (action: 'create' | 'edit' | 'delete') =>
    page.props.auth.can[`users.${action}`] ?? false;

// Roles can be renamed or deleted in "Roles y Permisos", so default to whatever non-admin role exists.
const defaultRole = props.roles.find((r) => r !== 'admin') ?? '';
const form = useForm({ name: '', email: '', role: defaultRole, password: '' });
const editing = ref<Row | null>(null);
const formOpen = ref(false);

function openForm(user: Row | null): void {
    editing.value = user;
    form.clearErrors();
    form.defaults({
        name: user?.name ?? '',
        email: user?.email ?? '',
        role: user?.role ?? defaultRole,
        password: '',
    });
    form.reset();
    formOpen.value = true;
}

function submit(): void {
    const options = { onSuccess: () => (formOpen.value = false) };

    if (editing.value) {
        form.submit(update(editing.value.id), options);
    } else {
        form.submit(store(), options);
    }
}

const deleting = ref<Row | null>(null);
const deleteOpen = ref(false);
const deleteForm = useForm({});

function confirmDelete(user: Row): void {
    deleting.value = user;
    deleteOpen.value = true;
}

function destroyUser(): void {
    deleteForm.submit(destroy(deleting.value!.id), {
        preserveScroll: true,
        onSuccess: () => (deleteOpen.value = false),
    });
}
</script>

<template>
    <PageHeader
        title="Usuarios"
        description="Quién entra a Wanqara y qué puede hacer cada persona."
    >
        <Button v-if="can('create')" type="button" @click="openForm(null)">
            <Plus aria-hidden="true" /> Nuevo Usuario
        </Button>
    </PageHeader>

    <Card>
        <div class="-m-6 overflow-x-auto">
            <table class="w-full min-w-[640px] text-left">
                <thead
                    class="bg-surface-table-header text-xs font-semibold text-ink-soft"
                >
                    <tr>
                        <th scope="col" class="px-6 py-3">Nombre</th>
                        <th scope="col" class="px-4 py-3">Rol</th>
                        <th scope="col" class="px-4 py-3">Seguridad</th>
                        <th scope="col" class="px-4 py-3">Creado</th>
                        <th scope="col" class="px-6 py-3">
                            <span class="sr-only">Acciones</span>
                        </th>
                    </tr>
                </thead>
                <tbody class="divide-y">
                    <tr
                        v-for="user in props.users"
                        :key="user.id"
                        class="hover:bg-surface-hover"
                    >
                        <td class="px-6 py-3">
                            <div class="flex items-center gap-3">
                                <span
                                    class="flex size-9 shrink-0 items-center justify-center rounded-full bg-surface-selected text-xs font-semibold text-primary-500"
                                    aria-hidden="true"
                                    >{{ initials(user.name) }}</span
                                >
                                <div class="min-w-0">
                                    <p class="font-medium">
                                        {{ user.name }}
                                        <span
                                            v-if="user.id === me"
                                            class="font-normal text-ink-soft"
                                            >(tú)</span
                                        >
                                    </p>
                                    <p class="truncate text-xs text-ink-soft">
                                        {{ user.email }}
                                    </p>
                                </div>
                            </div>
                        </td>
                        <td class="px-4 py-3">
                            <Badge
                                :tone="
                                    user.role === 'admin'
                                        ? 'primary'
                                        : user.role
                                          ? 'neutral'
                                          : 'warning'
                                "
                            >
                                {{
                                    user.role
                                        ? (roleLabels[user.role] ?? user.role)
                                        : 'Sin rol'
                                }}
                            </Badge>
                        </td>
                        <td class="px-4 py-3">
                            <Badge v-if="user.two_factor" tone="success">
                                <ShieldCheck
                                    class="size-3.5"
                                    aria-hidden="true"
                                />
                                2 pasos activo
                            </Badge>
                            <span v-else class="text-xs text-ink-soft"
                                >Solo contraseña</span
                            >
                        </td>
                        <td class="px-4 py-3 text-ink-soft tabular-nums">
                            {{ user.created_at }}
                        </td>
                        <td class="px-6 py-3">
                            <div class="flex justify-end gap-1">
                                <Button
                                    v-if="can('edit')"
                                    type="button"
                                    variant="text"
                                    size="icon"
                                    :aria-label="`Editar a ${user.name}`"
                                    @click="openForm(user)"
                                >
                                    <Pencil aria-hidden="true" />
                                </Button>
                                <Button
                                    v-if="can('delete') && user.id !== me"
                                    type="button"
                                    variant="text"
                                    size="icon"
                                    class="hover:bg-light-error hover:text-error-ink"
                                    :aria-label="`Eliminar a ${user.name}`"
                                    @click="confirmDelete(user)"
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
        :title="editing ? 'Editar Usuario' : 'Nuevo Usuario'"
        :description="
            editing
                ? undefined
                : 'La cuenta queda verificada; comparte la contraseña por un canal seguro.'
        "
    >
        <form class="grid gap-4" @submit.prevent="submit">
            <Field
                id="u-name"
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
                    autocomplete="off"
                    :aria-invalid="f.invalid"
                    :aria-describedby="f.describedBy"
                    :class="inputClass"
                />
            </Field>
            <Field
                id="u-email"
                label="Correo Electrónico"
                required
                :error="form.errors.email"
                v-slot="f"
            >
                <input
                    :id="f.id"
                    v-model="form.email"
                    type="email"
                    required
                    autocomplete="off"
                    :aria-invalid="f.invalid"
                    :aria-describedby="f.describedBy"
                    :class="inputClass"
                />
            </Field>
            <Field
                id="u-role"
                label="Rol"
                required
                :error="form.errors.role"
                hint="Lo que puede hacer cada rol se define en Roles y Permisos."
                v-slot="f"
            >
                <select
                    :id="f.id"
                    v-model="form.role"
                    :aria-invalid="f.invalid"
                    :aria-describedby="f.describedBy"
                    :class="inputClass"
                >
                    <option v-for="r in roles" :key="r" :value="r">
                        {{ roleLabels[r] ?? r }}
                    </option>
                </select>
            </Field>
            <Field
                id="u-password"
                label="Contraseña"
                :required="!editing"
                :error="form.errors.password"
                :hint="
                    editing
                        ? 'Déjala vacía para conservar la actual.'
                        : undefined
                "
                v-slot="f"
            >
                <PasswordInput
                    :id="f.id"
                    v-model="form.password"
                    :required="!editing"
                    autocomplete="new-password"
                    :aria-invalid="f.invalid"
                    :aria-describedby="f.describedBy"
                />
            </Field>

            <div class="mt-2 flex justify-end gap-2">
                <Button type="button" variant="text" @click="formOpen = false">
                    Cancelar
                </Button>
                <Button :loading="form.processing">
                    {{ editing ? 'Guardar Cambios' : 'Crear Usuario' }}
                </Button>
            </div>
        </form>
    </Modal>

    <Modal
        v-model:open="deleteOpen"
        title="Eliminar Usuario"
        :description="`${deleting?.name} perderá el acceso de inmediato. Esta acción no se puede deshacer.`"
    >
        <div class="flex justify-end gap-2">
            <Button type="button" variant="text" @click="deleteOpen = false">
                Cancelar
            </Button>
            <Button
                type="button"
                variant="danger"
                :loading="deleteForm.processing"
                @click="destroyUser"
            >
                Eliminar
            </Button>
        </div>
    </Modal>
</template>
