<script setup lang="ts">
import { Form, Head } from '@inertiajs/vue3';
import Button from '@/components/Button.vue';
import Field from '@/components/Field.vue';
import PasswordInput from '@/components/PasswordInput.vue';
import { store } from '@/routes/password/confirm';

defineOptions({
    layout: {
        title: 'Confirma tu Contraseña',
        description:
            'Es una zona protegida. Confirma tu contraseña para continuar.',
    },
});
</script>

<template>
    <Head title="Confirmar Contraseña" />

    <Form
        v-bind="store.form()"
        reset-on-success
        v-slot="{ errors, processing }"
        class="grid gap-4"
    >
        <Field
            id="password"
            label="Contraseña"
            required
            :error="errors.password"
            v-slot="f"
        >
            <PasswordInput
                :id="f.id"
                v-focus
                name="password"
                required
                autocomplete="current-password"
                :aria-invalid="f.invalid"
                :aria-describedby="f.describedBy"
            />
        </Field>

        <Button
            size="lg"
            block
            :loading="processing"
            class="mt-2"
            data-test="confirm-password-button"
        >
            Confirmar
        </Button>
    </Form>
</template>
