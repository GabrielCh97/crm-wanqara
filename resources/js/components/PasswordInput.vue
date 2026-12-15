<script setup lang="ts">
import { Eye, EyeOff } from '@lucide/vue';
import type { Component } from 'vue';
import { ref } from 'vue';
import { inputClass } from '@/lib/ui';

defineOptions({ inheritAttrs: false });
defineProps<{ icon?: Component }>();
// Sirve con v-model (useForm) y sin él (formularios nativos con name).
const model = defineModel<string>();

const visible = ref(false);
</script>

<template>
    <div class="relative">
        <component
            :is="icon"
            v-if="icon"
            class="pointer-events-none absolute top-1/2 left-3 size-[18px] -translate-y-1/2 text-ink-muted"
            aria-hidden="true"
        />
        <input
            v-bind="$attrs"
            v-model="model"
            :type="visible ? 'text' : 'password'"
            :class="[inputClass, 'pr-11', icon && 'pl-10']"
        />
        <button
            type="button"
            class="absolute inset-y-0 right-0 flex w-11 items-center justify-center rounded-r-md text-ink-muted hover:text-ink"
            :aria-label="visible ? 'Ocultar contraseña' : 'Mostrar contraseña'"
            :aria-pressed="visible"
            @click="visible = !visible"
        >
            <component
                :is="visible ? EyeOff : Eye"
                class="size-[18px]"
                aria-hidden="true"
            />
        </button>
    </div>
</template>
