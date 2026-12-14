<script setup lang="ts">
import { Head } from '@inertiajs/vue3';

defineProps<{ title: string; description?: string }>();
</script>

<template>
    <Head :title="title" />
    <div class="mb-6 flex flex-wrap items-end justify-between gap-4">
        <div>
            <h1 class="text-2xl font-semibold text-ink">{{ title }}</h1>
            <p v-if="description" class="mt-1 text-ink-soft">
                {{ description }}
            </p>
        </div>
        <div class="flex items-center gap-2">
            <slot />
        </div>
    </div>
</template>
