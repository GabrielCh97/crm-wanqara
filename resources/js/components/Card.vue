<script setup lang="ts">
defineProps<{ title?: string; description?: string }>();
</script>

<template>
    <section class="rounded-md bg-white shadow-card">
        <header
            v-if="title || $slots.actions"
            class="flex flex-wrap items-start justify-between gap-3 px-6 pt-5"
        >
            <div class="min-w-0">
                <h2 class="text-[17px] font-semibold text-ink">{{ title }}</h2>
                <p v-if="description" class="mt-1 text-ink-soft">
                    {{ description }}
                </p>
            </div>
            <div class="flex items-center gap-2">
                <slot name="actions" />
            </div>
        </header>
        <div class="p-6">
            <slot />
        </div>
    </section>
</template>
