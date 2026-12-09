<script setup lang="ts">
defineProps<{
    label: string;
    error?: string;
    hint?: string;
}>();
</script>

<template>
    <label class="block">
        <span
            class="mb-1.5 flex items-baseline justify-between gap-2 text-[13px] font-medium text-slate-700"
        >
            <span>{{ label }}</span>
            <span v-if="hint" class="text-[11px] font-normal text-slate-400">
                {{ hint }}
            </span>
        </span>
        <slot />
        <span v-if="error" class="mt-1.5 block text-xs text-rose-600">
            {{ error }}
        </span>
    </label>
</template>
