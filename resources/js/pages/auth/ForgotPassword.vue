<script setup lang="ts">
import { Form, Head } from '@inertiajs/vue3';
import Button from '@/components/Button.vue';
import Field from '@/components/Field.vue';
import { inputClass } from '@/lib/ui';
import { login } from '@/routes';
import { email } from '@/routes/password';

defineOptions({
    layout: {
        title: 'Recuperar Contraseña',
        description:
            'Escribe tu correo y te enviaremos un enlace para crear una nueva contraseña.',
    },
});

defineProps<{ status?: string }>();
</script>

<template>
    <Head title="Recuperar Contraseña" />

    <p
        v-if="status"
        class="mb-5 rounded-md bg-light-success px-4 py-3 font-medium text-success-ink"
        role="status"
    >
        {{ status }}
    </p>

    <Form
        v-bind="email.form()"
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
                :class="inputClass"
            />
        </Field>

        <Button size="lg" block :loading="processing" class="mt-2">
            Enviar Enlace
        </Button>
        <Button variant="text" :href="login()" block>
            Volver a Iniciar Sesión
        </Button>
    </Form>
</template>
