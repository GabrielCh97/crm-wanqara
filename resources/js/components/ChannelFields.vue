<script setup lang="ts">
import { computed } from 'vue';
import Badge from '@/components/Badge.vue';
import Field from '@/components/Field.vue';
import { inputClass } from '@/lib/ui';

export type ChannelType = 'whatsapp' | 'messenger' | 'instagram' | 'tiktok';

export type Channel = {
    id: number;
    type: ChannelType;
    external_id: string;
    name: string | null;
    display_name: string | null;
    phone_number: string | null;
    waba_id: string | null;
    facebook_page_id: string | null;
    has_access_token: boolean;
    webhook_verified: boolean;
};

const props = defineProps<{
    type: ChannelType;
    channel?: Channel;
    errors: Record<string, string | undefined>;
}>();

// Ids únicos por formulario para que cada label apunte a su campo.
const prefix = computed(() => `ch-${props.channel?.id ?? 'new'}`);

const text = computed(
    () =>
        ({
            whatsapp: {
                name: 'Mi número principal',
                externalLabel: 'Phone Number ID (Meta)',
                externalPlaceholder: 'Ej. 123456789012345',
                tokenLabel: 'Access Token',
            },
            messenger: {
                name: 'Mi página principal',
                externalLabel: 'Page ID',
                externalPlaceholder: 'ID de la página de Facebook',
                tokenLabel: 'Page Access Token',
            },
            instagram: {
                name: 'Mi cuenta de Instagram',
                externalLabel: 'Instagram Account ID',
                externalPlaceholder: 'ID de la cuenta profesional de Instagram',
                tokenLabel: 'Access Token',
            },
            tiktok: {
                name: 'Mi cuenta de TikTok',
                externalLabel: 'Business ID (TikTok)',
                externalPlaceholder: 'ID de la cuenta Business de TikTok',
                tokenLabel: 'Access Token',
            },
        })[props.type],
);
</script>

<template>
    <div class="grid gap-4 sm:grid-cols-2">
        <Field
            :id="`${prefix}-name`"
            label="Etiqueta"
            :error="errors.name"
            v-slot="f"
        >
            <input
                :id="f.id"
                name="name"
                :value="channel?.name ?? ''"
                :placeholder="text.name"
                :aria-invalid="f.invalid"
                :aria-describedby="f.describedBy"
                :class="inputClass"
            />
        </Field>

        <Field
            v-if="type === 'whatsapp'"
            :id="`${prefix}-phone`"
            label="Número de teléfono"
            :error="errors.phone_number"
            v-slot="f"
        >
            <input
                :id="f.id"
                name="phone_number"
                type="tel"
                :value="channel?.phone_number ?? ''"
                placeholder="+593990000000"
                :aria-invalid="f.invalid"
                :aria-describedby="f.describedBy"
                :class="inputClass"
            />
        </Field>

        <Field
            :id="`${prefix}-external`"
            :label="text.externalLabel"
            required
            :error="errors.external_id"
            v-slot="f"
        >
            <input
                :id="f.id"
                name="external_id"
                required
                :value="channel?.external_id ?? ''"
                :placeholder="text.externalPlaceholder"
                :aria-invalid="f.invalid"
                :aria-describedby="f.describedBy"
                :class="inputClass"
            />
        </Field>

        <Field
            :id="`${prefix}-token`"
            :label="text.tokenLabel"
            :error="errors.access_token"
        >
            <template #aside>
                <Badge v-if="channel?.has_access_token" tone="success"
                    >Guardado</Badge
                >
            </template>
            <template #default="f">
                <input
                    :id="f.id"
                    name="access_token"
                    type="password"
                    autocomplete="off"
                    :placeholder="
                        channel?.has_access_token
                            ? 'Déjalo vacío para conservar el actual'
                            : 'Pega aquí el token'
                    "
                    :aria-invalid="f.invalid"
                    :aria-describedby="f.describedBy"
                    :class="inputClass"
                />
            </template>
        </Field>

        <Field
            v-if="type === 'whatsapp'"
            :id="`${prefix}-waba`"
            label="WABA ID"
            :error="errors.waba_id"
            v-slot="f"
        >
            <input
                :id="f.id"
                name="waba_id"
                :value="channel?.waba_id ?? ''"
                placeholder="ID de la cuenta de WhatsApp Business"
                :aria-invalid="f.invalid"
                :aria-describedby="f.describedBy"
                :class="inputClass"
            />
        </Field>

        <Field
            v-if="type !== 'whatsapp'"
            :id="`${prefix}-display`"
            label="Nombre visible (opcional)"
            :error="errors.display_name"
            v-slot="f"
        >
            <input
                :id="f.id"
                name="display_name"
                :value="channel?.display_name ?? ''"
                :aria-invalid="f.invalid"
                :aria-describedby="f.describedBy"
                :class="inputClass"
            />
        </Field>

        <Field
            v-if="type === 'instagram'"
            :id="`${prefix}-fbpage`"
            label="Facebook Page ID (opcional)"
            :error="errors.facebook_page_id"
            v-slot="f"
        >
            <input
                :id="f.id"
                name="facebook_page_id"
                :value="channel?.facebook_page_id ?? ''"
                placeholder="Por defecto = ID externo"
                :aria-invalid="f.invalid"
                :aria-describedby="f.describedBy"
                :class="inputClass"
            />
        </Field>
    </div>
</template>
