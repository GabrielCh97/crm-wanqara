<script setup lang="ts">
import type { Component } from 'vue';

defineProps<{ title?: string; description?: string; icon?: Component }>();
</script>

<template>
    <section class="rounded-md bg-white shadow-card">
        <header
            v-if="title || $slots.actions"
            class="flex flex-wrap items-start justify-between gap-3 px-6 pt-5"
        >
            <span
                v-if="icon"
                class="flex size-10 shrink-0 items-center justify-center rounded-md bg-surface-selected text-primary-500"
                aria-hidden="true"
            >
                <component :is="icon" class="size-5" />
            </span>
            <div class="min-w-0 flex-1">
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
