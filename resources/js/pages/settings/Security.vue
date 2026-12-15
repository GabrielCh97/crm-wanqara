<script setup lang="ts">
import { Form, usePage } from '@inertiajs/vue3';
import { Info, KeyRound, Lock } from '@lucide/vue';
import { computed } from 'vue';
import SecurityController from '@/actions/App/Http/Controllers/Settings/SecurityController';
import Badge from '@/components/Badge.vue';
import Button from '@/components/Button.vue';
import Card from '@/components/Card.vue';
import Field from '@/components/Field.vue';
import PageHeader from '@/components/PageHeader.vue';
import PasswordInput from '@/components/PasswordInput.vue';

// 2FA is out of scope: the controller may still send its props while Fortify has the feature on.
defineOptions({ inheritAttrs: false });
defineProps<{ passwordRules: string }>();

const user = computed(() => usePage().props.auth.user);
</script>

<template>
    <PageHeader title="Seguridad" description="La contraseña de tu cuenta." />

    <div
        class="grid max-w-5xl items-start gap-5 lg:grid-cols-[minmax(0,1fr)_300px]"
    >
        <Card
            title="Cambiar Contraseña"
            description="Usa una contraseña larga que no repitas en otros sitios."
            :icon="KeyRound"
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
                        :icon="Lock"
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
                            :icon="KeyRound"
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
                            :icon="KeyRound"
                            name="password_confirmation"
                            autocomplete="new-password"
                            :passwordrules="passwordRules"
                            :aria-invalid="f.invalid"
                            :aria-describedby="f.describedBy"
                        />
                    </Field>
                </div>
                <div class="-mx-6 -mb-6 flex justify-end border-t px-6 py-4">
                    <Button
                        :loading="processing"
                        class="shadow-primary"
                        data-test="update-password-button"
                    >
                        Actualizar Contraseña
                    </Button>
                </div>
            </Form>
        </Card>

        <aside class="grid gap-5" aria-label="Estado de seguridad">
            <section class="rounded-md bg-white p-6 shadow-card">
                <h2 class="font-semibold text-ink">Estado de tu Cuenta</h2>
                <dl class="mt-3 divide-y text-[13px]">
                    <div class="flex items-center justify-between gap-3 py-3">
                        <dt class="text-ink-soft">Contraseña</dt>
                        <dd><Badge tone="success">Configurada</Badge></dd>
                    </div>
                    <div class="flex items-center justify-between gap-3 pt-3">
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
                </dl>
            </section>

            <div class="flex gap-3 rounded-md bg-light-info p-4 text-[13px]">
                <Info class="size-[18px] shrink-0 text-info" aria-hidden="true" />
                <div class="text-ink">
                    <p class="font-medium">Una buena contraseña</p>
                    <ul class="mt-1 list-disc space-y-0.5 pl-4 text-ink-soft">
                        <li>Tiene 12 caracteres o más.</li>
                        <li>Puede ser una frase fácil de recordar.</li>
                        <li>No la usas en ningún otro sitio.</li>
                    </ul>
                </div>
            </div>
        </aside>
    </div>
</template>
