<script setup lang="ts">
withDefaults(
    defineProps<{
        tone?: 'primary' | 'success' | 'error' | 'warning' | 'info' | 'neutral';
    }>(),
    { tone: 'neutral' },
);

const tones = {
    primary: 'bg-surface-selected text-primary-500',
    success: 'bg-light-success text-success-ink',
    error: 'bg-light-error text-error-ink',
    warning: 'bg-light-warning text-warning-ink',
    info: 'bg-light-info text-primary-700',
    neutral: 'bg-surface-muted-2 text-ink-soft',
};
</script>

<template>
    <span
        :class="[
            'inline-flex items-center gap-1 rounded-full px-2.5 py-0.5 text-xs font-medium whitespace-nowrap',
            tones[tone],
        ]"
    >
        <slot />
    </span>
</template>
