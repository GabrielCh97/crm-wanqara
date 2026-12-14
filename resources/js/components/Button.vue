<script setup lang="ts">
import type { InertiaLinkProps } from '@inertiajs/vue3';
import { Link } from '@inertiajs/vue3';
import { LoaderCircle } from '@lucide/vue';

// DS action hierarchy: one solid primary per group; secondary = blue subtone; text = tertiary.
const props = withDefaults(
    defineProps<{
        variant?:
            | 'primary'
            | 'secondary'
            | 'outline'
            | 'text'
            | 'danger'
            | 'danger-soft';
        size?: 'md' | 'lg' | 'icon';
        block?: boolean;
        loading?: boolean;
        href?: InertiaLinkProps['href'];
        type?: 'button' | 'submit';
    }>(),
    { variant: 'primary', size: 'md', type: 'submit' },
);

const variants = {
    primary:
        'bg-primary-500 text-white hover:bg-primary-600 active:bg-primary-700',
    secondary:
        'bg-surface-selected text-primary-500 hover:bg-primary-100 active:bg-primary-200',
    outline:
        'border border-primary-200 bg-white text-primary-500 hover:bg-primary-50',
    text: 'text-ink-soft hover:bg-surface-hover hover:text-ink',
    danger: 'bg-danger text-white hover:bg-error-ink',
    'danger-soft': 'bg-light-error text-error-ink hover:bg-red-100',
};

const sizes = {
    md: 'h-10 px-4 text-sm',
    lg: 'h-11 px-5 text-[15px]',
    icon: 'size-10',
};
</script>

<template>
    <component
        :is="href ? Link : 'button'"
        :href="href"
        :type="href ? undefined : type"
        :disabled="href ? undefined : loading"
        :aria-busy="loading || undefined"
        :class="[
            'inline-flex shrink-0 items-center justify-center gap-2 rounded-md font-medium whitespace-nowrap transition-colors duration-200 disabled:pointer-events-none disabled:opacity-60 [&_svg]:size-[18px] [&_svg]:shrink-0',
            variants[props.variant],
            sizes[props.size],
            block && 'w-full',
        ]"
    >
        <LoaderCircle v-if="loading" class="animate-spin" aria-hidden="true" />
        <slot />
    </component>
</template>
