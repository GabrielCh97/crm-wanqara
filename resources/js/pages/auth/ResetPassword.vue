<script setup lang="ts">
import { Form, Head } from '@inertiajs/vue3';
import Button from '@/components/Button.vue';
import Field from '@/components/Field.vue';
import PasswordInput from '@/components/PasswordInput.vue';
import { inputClass } from '@/lib/ui';
import { update } from '@/routes/password';

defineOptions({
    layout: {
        title: 'Nueva Contraseña',
        description: 'Elige una contraseña larga que no uses en otro sitio.',
    },
});

defineProps<{ token: string; email: string; passwordRules: string }>();
</script>

<template>
    <Head title="Nueva Contraseña" />

    <Form
        v-bind="update.form()"
        :transform="(data) => ({ ...data, token, email })"
        :reset-on-success="['password', 'password_confirmation']"
        v-slot="{ errors, processing }"
        class="grid gap-4"
    >
        <Field
            id="email"
            label="Correo Electrónico"
            :error="errors.email"
            v-slot="f"
        >
            <input
                :id="f.id"
                type="email"
                :value="email"
                readonly
                autocomplete="username"
                :aria-describedby="f.describedBy"
                :class="inputClass"
            />
        </Field>

        <Field
            id="password"
            label="Contraseña Nueva"
            required
            :error="errors.password"
            v-slot="f"
        >
            <PasswordInput
                :id="f.id"
                v-focus
                name="password"
                required
                autocomplete="new-password"
                :passwordrules="passwordRules"
                :aria-invalid="f.invalid"
                :aria-describedby="f.describedBy"
            />
        </Field>

        <Field
            id="password_confirmation"
            label="Confirmar Contraseña"
            required
            :error="errors.password_confirmation"
            v-slot="f"
        >
            <PasswordInput
                :id="f.id"
                name="password_confirmation"
                required
                autocomplete="new-password"
                :passwordrules="passwordRules"
                :aria-invalid="f.invalid"
                :aria-describedby="f.describedBy"
            />
        </Field>

        <Button
            size="lg"
            block
            :loading="processing"
            class="mt-2"
            data-test="reset-password-button"
        >
            Guardar Contraseña
        </Button>
    </Form>
</template>
