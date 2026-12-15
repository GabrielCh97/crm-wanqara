<script setup lang="ts">
import { Form, Link, usePage } from '@inertiajs/vue3';
import { Info, Mail, UserRound } from '@lucide/vue';
import { computed } from 'vue';
import ProfileController from '@/actions/App/Http/Controllers/Settings/ProfileController';
import Badge from '@/components/Badge.vue';
import Button from '@/components/Button.vue';
import Card from '@/components/Card.vue';
import Field from '@/components/Field.vue';
import PageHeader from '@/components/PageHeader.vue';
import { initials, inputClass, roleLabels } from '@/lib/ui';
import { edit as securityEdit } from '@/routes/security';
import { send } from '@/routes/verification';

defineProps<{ mustVerifyEmail: boolean; status?: string }>();

const page = usePage();
const user = computed(() => page.props.auth.user);
const role = computed(() => {
    const name = page.props.auth.roles[0];

    return name ? (roleLabels[name] ?? name) : 'Sin rol';
});
const memberSince = computed(() =>
    new Intl.DateTimeFormat('es-EC', { dateStyle: 'medium' }).format(
        new Date(user.value.created_at),
    ),
);
</script>

<template>
    <PageHeader
        title="Mi Perfil"
        description="Tu nombre y el correo con el que inicias sesión."
    />

    <div
        class="grid max-w-5xl items-start gap-5 lg:grid-cols-[minmax(0,1fr)_300px]"
    >
        <Card
            title="Datos Personales"
            description="Así te verán los demás en Wanqara."
            :icon="UserRound"
        >
            <Form
                v-bind="ProfileController.update.form()"
                :options="{ preserveScroll: true }"
                class="grid gap-5"
                v-slot="{ errors, processing }"
            >
                <Field
                    id="name"
                    label="Nombre"
                    required
                    :error="errors.name"
                    v-slot="f"
                >
                    <div class="relative">
                        <UserRound
                            class="pointer-events-none absolute top-1/2 left-3 size-[18px] -translate-y-1/2 text-ink-muted"
                            aria-hidden="true"
                        />
                        <input
                            :id="f.id"
                            name="name"
                            :value="user.name"
                            required
                            autocomplete="name"
                            :aria-invalid="f.invalid"
                            :aria-describedby="f.describedBy"
                            :class="[inputClass, 'pl-10']"
                        />
                    </div>
                </Field>

                <Field
                    id="email"
                    label="Correo Electrónico"
                    required
                    :error="errors.email"
                    hint="Si lo cambias, tendrás que verificar el nuevo correo."
                    v-slot="f"
                >
                    <div class="relative">
                        <Mail
                            class="pointer-events-none absolute top-1/2 left-3 size-[18px] -translate-y-1/2 text-ink-muted"
                            aria-hidden="true"
                        />
                        <input
                            :id="f.id"
                            type="email"
                            name="email"
                            :value="user.email"
                            required
                            autocomplete="username"
                            :aria-invalid="f.invalid"
                            :aria-describedby="f.describedBy"
                            :class="[inputClass, 'pl-10']"
                        />
                    </div>
                </Field>

                <p
                    v-if="mustVerifyEmail && !user.email_verified_at"
                    class="rounded-md bg-light-warning px-4 py-3 text-warning-ink"
                >
                    Tu correo aún no está verificado.
                    <Link
                        :href="send()"
                        as="button"
                        class="font-medium underline underline-offset-4"
                    >
                        Reenviar el enlace de verificación
                    </Link>
                    <span
                        v-if="status === 'verification-link-sent'"
                        class="mt-1 block font-medium"
                        role="status"
                        >Enlace enviado. Revisa tu correo.</span
                    >
                </p>

                <div class="-mx-6 -mb-6 flex justify-end border-t px-6 py-4">
                    <Button
                        :loading="processing"
                        class="shadow-primary"
                        data-test="update-profile-button"
                    >
                        Guardar Cambios
                    </Button>
                </div>
            </Form>
        </Card>

        <aside class="grid gap-5" aria-label="Resumen de tu cuenta">
            <section class="rounded-md bg-white p-6 text-center shadow-card">
                <span
                    class="mx-auto flex size-16 items-center justify-center rounded-full bg-primary-500 text-xl font-semibold text-white"
                    aria-hidden="true"
                    >{{ initials(user.name) }}</span
                >
                <p class="mt-3 font-semibold text-ink">{{ user.name }}</p>
                <p class="truncate text-[13px] text-ink-soft">
                    {{ user.email }}
                </p>
                <Badge tone="primary" class="mt-3">{{ role }}</Badge>

                <dl class="mt-5 divide-y border-t text-left text-[13px]">
                    <div class="flex items-center justify-between gap-3 py-3">
                        <dt class="text-ink-soft">Correo</dt>
                        <dd>
                            <Badge
                                :tone="
                                    user.email_verified_at
                                        ? 'success'
                                        : 'warning'
                                "
                            >
                                {{
                                    user.email_verified_at
                                        ? 'Verificado'
                                        : 'Sin verificar'
                                }}
                            </Badge>
                        </dd>
                    </div>
                    <div class="flex items-center justify-between gap-3 pt-3">
                        <dt class="text-ink-soft">Miembro desde</dt>
                        <dd class="font-medium whitespace-nowrap text-ink">{{ memberSince }}</dd>
                    </div>
                </dl>
            </section>

            <div class="flex gap-3 rounded-md bg-light-info p-4 text-[13px]">
                <Info class="size-[18px] shrink-0 text-info" aria-hidden="true" />
                <p class="text-ink">
                    ¿Quieres cambiar tu contraseña?
                    <Link
                        :href="securityEdit()"
                        class="font-medium text-primary-500 hover:underline"
                        >Ir a Seguridad</Link
                    >
                </p>
            </div>
        </aside>
    </div>
</template>
