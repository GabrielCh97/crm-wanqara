<script setup lang="ts">
import { Eye, EyeOff } from '@lucide/vue';
import { ref } from 'vue';
import { inputClass } from '@/lib/ui';

defineOptions({ inheritAttrs: false });

const visible = ref(false);
</script>

<template>
    <div class="relative">
        <input
            v-bind="$attrs"
            :type="visible ? 'text' : 'password'"
            :class="[inputClass, 'pr-11']"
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
