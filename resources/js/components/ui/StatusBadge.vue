<script setup lang="ts">
import type { StatusKey } from '@/types/panel';

defineProps<{
    status: StatusKey;
    label: string;
}>();
</script>

<template>
    <span
        class="inline-flex items-center gap-1.5 rounded-full px-2.5 py-1 text-[11px] font-medium ring-1 ring-inset"
        :class="
            status === 'active'
                ? 'bg-emerald-50 text-emerald-700 ring-emerald-600/20'
                : 'bg-amber-50 text-amber-700 ring-amber-600/20'
        "
    >
        <span
            class="h-1.5 w-1.5 rounded-full"
            :class="status === 'active' ? 'bg-emerald-500' : 'bg-amber-500'"
        />
        {{ label }}
    </span>
</template>
