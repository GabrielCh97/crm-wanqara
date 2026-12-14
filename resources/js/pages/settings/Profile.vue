<script setup lang="ts">
import { Form, Link, usePage } from '@inertiajs/vue3';
import { computed } from 'vue';
import ProfileController from '@/actions/App/Http/Controllers/Settings/ProfileController';
import Button from '@/components/Button.vue';
import Card from '@/components/Card.vue';
import Field from '@/components/Field.vue';
import PageHeader from '@/components/PageHeader.vue';
import { inputClass } from '@/lib/ui';
import { send } from '@/routes/verification';

defineProps<{ mustVerifyEmail: boolean; status?: string }>();

const user = computed(() => usePage().props.auth.user);
</script>

<template>
    <PageHeader
        title="Mi Perfil"
        description="Tu nombre y el correo con el que inicias sesión."
    />

    <Card class="max-w-2xl">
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
                <input
                    :id="f.id"
                    name="name"
                    :value="user.name"
                    required
                    autocomplete="name"
                    :aria-invalid="f.invalid"
                    :aria-describedby="f.describedBy"
                    :class="inputClass"
                />
            </Field>

            <Field
                id="email"
                label="Correo Electrónico"
                required
                :error="errors.email"
                hint="Si lo cambias, tendrás que verificar el nuevo correo."
                v-slot="f"
            >
                <input
                    :id="f.id"
                    type="email"
                    name="email"
                    :value="user.email"
                    required
                    autocomplete="username"
                    :aria-invalid="f.invalid"
                    :aria-describedby="f.describedBy"
                    :class="inputClass"
                />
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

            <div>
                <Button :loading="processing" data-test="update-profile-button">
                    Guardar
                </Button>
            </div>
        </Form>
    </Card>
</template>
