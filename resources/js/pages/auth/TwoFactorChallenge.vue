<script setup lang="ts">
import { Form, Head, setLayoutProps } from '@inertiajs/vue3';
import { ref, watchEffect } from 'vue';
import Button from '@/components/Button.vue';
import Field from '@/components/Field.vue';
import { inputClass } from '@/lib/ui';
import { store } from '@/routes/two-factor/login';

const recovery = ref(false);

watchEffect(() =>
    setLayoutProps(
        recovery.value
            ? {
                  title: 'Código de Recuperación',
                  description:
                      'Ingresa uno de los códigos de recuperación que guardaste al activar la verificación en dos pasos.',
              }
            : {
                  title: 'Verificación en Dos Pasos',
                  description:
                      'Ingresa el código de 6 dígitos de tu aplicación de autenticación.',
              },
    ),
);
</script>

<template>
    <Head title="Verificación en Dos Pasos" />

    <Form
        :key="String(recovery)"
        v-bind="store.form()"
        reset-on-error
        v-slot="{ errors, processing }"
        class="grid gap-4"
    >
        <Field
            v-if="!recovery"
            id="code"
            label="Código"
            required
            :error="errors.code"
            v-slot="f"
        >
            <input
                :id="f.id"
                v-focus
                name="code"
                required
                inputmode="numeric"
                pattern="[0-9]{6}"
                maxlength="6"
                autocomplete="one-time-code"
                placeholder="000000"
                :aria-invalid="f.invalid"
                :aria-describedby="f.describedBy"
                :class="[
                    inputClass,
                    'h-12 text-center text-xl tracking-[0.5em]',
                ]"
            />
        </Field>

        <Field
            v-else
            id="recovery_code"
            label="Código de Recuperación"
            required
            :error="errors.recovery_code"
            v-slot="f"
        >
            <input
                :id="f.id"
                v-focus
                name="recovery_code"
                required
                autocomplete="off"
                :aria-invalid="f.invalid"
                :aria-describedby="f.describedBy"
                :class="inputClass"
            />
        </Field>

        <Button size="lg" block :loading="processing" class="mt-2">
            Continuar
        </Button>
        <Button
            type="button"
            variant="text"
            block
            @click="recovery = !recovery"
        >
            {{
                recovery
                    ? 'Usar el código de la aplicación'
                    : 'Usar un código de recuperación'
            }}
        </Button>
    </Form>
</template>
