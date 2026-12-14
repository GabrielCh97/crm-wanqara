<script setup lang="ts">
import { Form } from '@inertiajs/vue3';
import SecurityController from '@/actions/App/Http/Controllers/Settings/SecurityController';
import Button from '@/components/Button.vue';
import Card from '@/components/Card.vue';
import Field from '@/components/Field.vue';
import PageHeader from '@/components/PageHeader.vue';
import PasswordInput from '@/components/PasswordInput.vue';
import TwoFactor from '@/components/TwoFactor.vue';

defineProps<{
    passwordRules: string;
    canManageTwoFactor: boolean;
    twoFactorEnabled?: boolean;
    requiresConfirmation?: boolean;
}>();
</script>

<template>
    <PageHeader
        title="Seguridad"
        description="Contraseña y verificación en dos pasos."
    />

    <div class="grid max-w-3xl gap-5">
        <Card
            title="Contraseña"
            description="Usa una contraseña larga que no repitas en otros sitios."
        >
            <Form
                v-bind="SecurityController.update.form()"
                :options="{ preserveScroll: true }"
                reset-on-success
                :reset-on-error="[
                    'password',
                    'password_confirmation',
                    'current_password',
                ]"
                class="grid gap-5"
                v-slot="{ errors, processing }"
            >
                <Field
                    id="current_password"
                    label="Contraseña Actual"
                    required
                    :error="errors.current_password"
                    v-slot="f"
                >
                    <PasswordInput
                        :id="f.id"
                        name="current_password"
                        autocomplete="current-password"
                        :aria-invalid="f.invalid"
                        :aria-describedby="f.describedBy"
                    />
                </Field>
                <div class="grid gap-5 sm:grid-cols-2">
                    <Field
                        id="password"
                        label="Contraseña Nueva"
                        required
                        :error="errors.password"
                        v-slot="f"
                    >
                        <PasswordInput
                            :id="f.id"
                            name="password"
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
                            autocomplete="new-password"
                            :passwordrules="passwordRules"
                            :aria-invalid="f.invalid"
                            :aria-describedby="f.describedBy"
                        />
                    </Field>
                </div>
                <div>
                    <Button
                        :loading="processing"
                        data-test="update-password-button"
                    >
                        Actualizar Contraseña
                    </Button>
                </div>
            </Form>
        </Card>

        <Card v-if="canManageTwoFactor" title="Verificación en Dos Pasos">
            <TwoFactor
                :enabled="twoFactorEnabled ?? false"
                :requires-confirmation="requiresConfirmation ?? false"
            />
        </Card>
    </div>
</template>
