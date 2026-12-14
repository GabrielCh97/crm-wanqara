<script setup lang="ts">
import { Form, useHttp } from '@inertiajs/vue3';
import { Copy, Eye, EyeOff, RefreshCw, ShieldCheck } from '@lucide/vue';
import { ref } from 'vue';
import { toast } from 'vue-sonner';
import Badge from '@/components/Badge.vue';
import Button from '@/components/Button.vue';
import Field from '@/components/Field.vue';
import Modal from '@/components/Modal.vue';
import { inputClass } from '@/lib/ui';
import {
    confirm,
    disable,
    enable,
    qrCode,
    recoveryCodes,
    regenerateRecoveryCodes,
    secretKey,
} from '@/routes/two-factor';

const props = defineProps<{
    enabled: boolean;
    requiresConfirmation: boolean;
}>();

const http = useHttp();
const setupOpen = ref(false);
const qr = ref<string | null>(null);
const key = ref<string | null>(null);
const codes = ref<string[]>([]);
const codesVisible = ref(false);

async function startSetup(): Promise<void> {
    setupOpen.value = true;

    try {
        const [q, k] = await Promise.all([
            http.submit(qrCode()) as Promise<{ svg: string }>,
            http.submit(secretKey()) as Promise<{ secretKey: string }>,
        ]);
        qr.value = q.svg;
        key.value = k.secretKey;
    } catch {
        toast.error('No se pudo cargar el código QR. Recarga la página.');
    }
}

async function loadCodes(): Promise<void> {
    try {
        codes.value = (await http.submit(recoveryCodes())) as string[];
    } catch {
        toast.error('No se pudieron cargar los códigos de recuperación.');
    }
}

async function toggleCodes(): Promise<void> {
    if (!codesVisible.value && !codes.value.length) {
        await loadCodes();
    }

    codesVisible.value = !codesVisible.value;
}

async function copyKey(): Promise<void> {
    await navigator.clipboard?.writeText(key.value ?? '');
    toast.success('Clave copiada');
}
</script>

<template>
    <div class="grid gap-4">
        <div class="flex flex-wrap items-center gap-3">
            <Badge :tone="props.enabled ? 'success' : 'neutral'">
                <ShieldCheck class="size-3.5" aria-hidden="true" />
                {{ props.enabled ? 'Activada' : 'Desactivada' }}
            </Badge>
            <p class="text-ink-soft">
                {{
                    props.enabled
                        ? 'Al iniciar sesión te pediremos el código de tu aplicación de autenticación.'
                        : 'Agrega una segunda capa: además de la contraseña, un código de 6 dígitos de tu teléfono.'
                }}
            </p>
        </div>

        <template v-if="!props.enabled">
            <Form
                v-bind="enable.form()"
                :options="{ preserveScroll: true }"
                @success="startSetup"
                v-slot="{ processing }"
            >
                <Button :loading="processing">
                    Activar Verificación en Dos Pasos
                </Button>
            </Form>
        </template>

        <template v-else>
            <div class="rounded-md border p-4">
                <div class="flex flex-wrap items-center justify-between gap-3">
                    <div>
                        <p class="font-medium">Códigos de recuperación</p>
                        <p class="text-ink-soft">
                            Úsalos si pierdes el teléfono. Cada uno sirve una
                            vez; guárdalos en un lugar seguro.
                        </p>
                    </div>
                    <div class="flex gap-2">
                        <Button
                            type="button"
                            variant="secondary"
                            @click="toggleCodes"
                        >
                            <component
                                :is="codesVisible ? EyeOff : Eye"
                                aria-hidden="true"
                            />
                            {{ codesVisible ? 'Ocultar' : 'Ver Códigos' }}
                        </Button>
                        <Form
                            v-if="codesVisible"
                            v-bind="regenerateRecoveryCodes.form()"
                            :options="{ preserveScroll: true }"
                            @success="loadCodes"
                            v-slot="{ processing }"
                        >
                            <Button variant="text" :loading="processing">
                                <RefreshCw aria-hidden="true" /> Regenerar
                            </Button>
                        </Form>
                    </div>
                </div>
                <ul
                    v-if="codesVisible"
                    class="mt-4 grid gap-1 rounded-md bg-surface-muted p-4 font-mono text-sm sm:grid-cols-2"
                >
                    <li v-for="code in codes" :key="code">{{ code }}</li>
                </ul>
            </div>

            <Form
                v-bind="disable.form()"
                :options="{ preserveScroll: true }"
                v-slot="{ processing }"
            >
                <Button variant="danger-soft" :loading="processing">
                    Desactivar
                </Button>
            </Form>
        </template>
    </div>

    <Modal
        v-model:open="setupOpen"
        title="Configura tu aplicación"
        description="Escanea el código con Google Authenticator, Microsoft Authenticator o similar."
    >
        <div class="grid gap-5">
            <div
                class="mx-auto flex size-56 items-center justify-center rounded-md border bg-white p-3"
            >
                <!-- SVG comes from our own server (Fortify), never from user input. -->
                <div
                    v-if="qr"
                    class="size-full [&_svg]:size-full"
                    v-html="qr"
                />
                <span v-else class="text-ink-soft">Cargando…</span>
            </div>

            <Field
                id="setup-key"
                label="¿No puedes escanear? Ingresa esta clave"
                v-slot="f"
            >
                <div class="flex gap-2">
                    <input
                        :id="f.id"
                        :value="key ?? ''"
                        readonly
                        :class="[inputClass, 'font-mono']"
                    />
                    <Button
                        type="button"
                        variant="text"
                        size="icon"
                        class="border border-line-input"
                        aria-label="Copiar clave"
                        @click="copyKey"
                    >
                        <Copy aria-hidden="true" />
                    </Button>
                </div>
            </Field>

            <Form
                v-if="requiresConfirmation"
                v-bind="confirm.form()"
                error-bag="confirmTwoFactorAuthentication"
                :options="{ preserveScroll: true }"
                reset-on-error
                @success="setupOpen = false"
                v-slot="{ errors, processing }"
                class="grid gap-4"
            >
                <Field
                    id="confirm-code"
                    label="Código de 6 dígitos"
                    required
                    :error="errors.code"
                    v-slot="f"
                >
                    <input
                        :id="f.id"
                        name="code"
                        required
                        inputmode="numeric"
                        pattern="[0-9]{6}"
                        maxlength="6"
                        autocomplete="one-time-code"
                        :aria-invalid="f.invalid"
                        :aria-describedby="f.describedBy"
                        :class="[inputClass, 'text-center tracking-[0.4em]']"
                    />
                </Field>
                <div class="flex justify-end gap-2">
                    <Button
                        type="button"
                        variant="text"
                        @click="setupOpen = false"
                    >
                        Más Tarde
                    </Button>
                    <Button :loading="processing">Confirmar</Button>
                </div>
            </Form>
            <div v-else class="flex justify-end">
                <Button type="button" @click="setupOpen = false">Listo</Button>
            </div>
        </div>
    </Modal>
</template>
