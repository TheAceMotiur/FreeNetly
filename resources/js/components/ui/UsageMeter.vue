<script setup lang="ts">
import { computed } from 'vue';

const props = defineProps<{
    label: string;
    value: string;
    percent: number;
}>();

const width = computed(() => `${Math.min(100, Math.max(props.percent, 0))}%`);

const barClass = computed(() => {
    if (props.percent >= 100) {
        return 'bg-[#d9534f]';
    }

    if (props.percent >= 80) {
        return 'bg-[#e08b28]';
    }

    return 'bg-[#63b565]';
});
</script>

<template>
    <div>
        <div class="flex items-center justify-between gap-3">
            <p class="text-[12px] font-semibold text-slate-700">{{ label }}</p>
            <p class="font-mono text-[11px] text-slate-600">{{ value }}</p>
        </div>
        <div
            class="mt-1.5 h-2.5 w-full overflow-hidden rounded-full bg-[#e9edf1] ring-1 ring-black/5 ring-inset"
        >
            <div
                class="h-full rounded-full transition-[width]"
                :class="barClass"
                :style="{ width }"
            />
        </div>
    </div>
</template>
