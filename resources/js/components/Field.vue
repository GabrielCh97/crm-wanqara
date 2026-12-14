<script setup lang="ts">
// Label + control + hint/error. The control gets `id`, `aria-invalid` and `aria-describedby` from the slot props.
const props = defineProps<{
    id: string;
    label: string;
    error?: string;
    hint?: string;
    required?: boolean;
}>();

const describedBy = () =>
    [props.error && `${props.id}-error`, props.hint && `${props.id}-hint`]
        .filter(Boolean)
        .join(' ') || undefined;
</script>

<template>
    <div class="grid gap-1.5">
        <div class="flex items-center justify-between gap-2">
            <label :for="id" class="text-[13px] font-medium text-ink">
                {{ label }}
                <span v-if="required" class="text-error-ink" aria-hidden="true"
                    >*</span
                >
            </label>
            <slot name="aside" />
        </div>
        <slot
            :id="id"
            :invalid="error ? true : undefined"
            :described-by="describedBy()"
        />
        <p v-if="hint" :id="`${id}-hint`" class="text-xs text-ink-soft">
            {{ hint }}
        </p>
        <p
            v-if="error"
            :id="`${id}-error`"
            class="text-xs font-medium text-error-ink"
            role="alert"
        >
            {{ error }}
        </p>
    </div>
</template>
