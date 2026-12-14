<script setup lang="ts">
import { X } from '@lucide/vue';
import { useTemplateRef, watch } from 'vue';

// Native <dialog>: focus moves in, Tab stays inside, Esc closes and focus returns to the opener.
defineProps<{ title: string; description?: string }>();
const open = defineModel<boolean>('open', { default: false });
const dialog = useTemplateRef('dialog');

watch(open, (value) => {
    if (value && !dialog.value?.open) {
        dialog.value?.showModal();
    } else if (!value && dialog.value?.open) {
        dialog.value.close();
    }
});
</script>

<template>
    <dialog
        ref="dialog"
        class="m-auto w-[calc(100%-2rem)] max-w-lg rounded-lg bg-white p-0 text-ink shadow-card"
        :aria-labelledby="`${$.uid}-title`"
        @close="open = false"
        @click.self="open = false"
    >
        <div v-if="open" class="p-6">
            <header class="mb-5 flex items-start justify-between gap-4">
                <div>
                    <h2 :id="`${$.uid}-title`" class="text-lg font-semibold">
                        {{ title }}
                    </h2>
                    <p v-if="description" class="mt-1 text-ink-soft">
                        {{ description }}
                    </p>
                </div>
                <button
                    type="button"
                    class="-m-2 flex size-10 items-center justify-center rounded-md text-ink-muted hover:bg-surface-hover hover:text-ink"
                    aria-label="Cerrar"
                    @click="open = false"
                >
                    <X class="size-5" aria-hidden="true" />
                </button>
            </header>
            <slot />
        </div>
    </dialog>
</template>
