<script setup lang="ts">
import { Form, Head, Link } from '@inertiajs/vue3';
import { Lock, Mail } from '@lucide/vue';
import Button from '@/components/Button.vue';
import Field from '@/components/Field.vue';
import PasswordInput from '@/components/PasswordInput.vue';
import { inputClass } from '@/lib/ui';
import { store } from '@/routes/login';
import { request } from '@/routes/password';

defineOptions({
    layout: {
        title: 'Iniciar Sesión',
        description:
            'Accede a Wanqara usando tu correo electrónico y contraseña.',
    },
});

defineProps<{ status?: string; canResetPassword: boolean }>();
</script>

<template>
    <Head title="Iniciar Sesión" />

    <p
        v-if="status"
        class="mb-5 rounded-md bg-light-success px-4 py-3 font-medium text-success-ink"
        role="status"
    >
        {{ status }}
    </p>

    <Form
        v-bind="store.form()"
        :reset-on-success="['password']"
        v-slot="{ errors, processing }"
        class="grid gap-4"
    >
        <Field
            id="email"
            label="Correo Electrónico"
            required
            :error="errors.email"
            v-slot="f"
        >
            <div class="relative">
                <Mail
                    class="pointer-events-none absolute top-1/2 left-3 size-[18px] -translate-y-1/2 text-ink-muted"
                    aria-hidden="true"
                />
                <input
                    :id="f.id"
                    v-focus
                    type="email"
                    name="email"
                    required
                    autocomplete="username"
                    placeholder="tu@empresa.com"
                    :aria-invalid="f.invalid"
                    :aria-describedby="f.describedBy"
                    :class="[inputClass, 'pl-10']"
                />
            </div>
        </Field>

        <Field
            id="password"
            label="Contraseña"
            required
            :error="errors.password"
        >
            <template #aside>
                <Link
                    v-if="canResetPassword"
                    :href="request()"
                    class="text-xs font-medium text-primary-500 hover:underline"
                >
                    ¿Olvidaste la contraseña?
                </Link>
            </template>
            <template #default="f">
                <div class="relative">
                    <Lock
                        class="pointer-events-none absolute top-1/2 left-3 z-10 size-[18px] -translate-y-1/2 text-ink-muted"
                        aria-hidden="true"
                    />
                    <PasswordInput
                        :id="f.id"
                        name="password"
                        required
                        autocomplete="current-password"
                        placeholder="Ingresa tu contraseña"
                        :aria-invalid="f.invalid"
                        :aria-describedby="f.describedBy"
                        class="pl-10"
                    />
                </div>
            </template>
        </Field>

        <label class="flex w-fit items-center gap-2.5 py-1 select-none">
            <input
                type="checkbox"
                name="remember"
                class="size-4 rounded border-line-input accent-primary-500"
            />
            Mantener sesión iniciada
        </label>

        <Button
            size="lg"
            block
            :loading="processing"
            class="mt-2 shadow-primary"
            data-test="login-button"
        >
            Iniciar Sesión
        </Button>
    </Form>
</template>
