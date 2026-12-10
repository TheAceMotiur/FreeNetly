<script setup lang="ts">
import { computed } from 'vue';
import type { EngineKey } from '@/types/panel';

const props = defineProps<{
    engine: EngineKey;
    label: string;
}>();

const tones: Record<EngineKey, string> = {
    hybrid: 'bg-indigo-50 text-indigo-700 ring-indigo-600/20',
    nginx: 'bg-emerald-50 text-emerald-700 ring-emerald-600/20',
    apache: 'bg-orange-50 text-orange-700 ring-orange-600/20',
    openlitespeed: 'bg-violet-50 text-violet-700 ring-violet-600/20',
    lighttpd: 'bg-sky-50 text-sky-700 ring-sky-600/20',
};

const dots: Record<EngineKey, string> = {
    hybrid: 'bg-indigo-500',
    nginx: 'bg-emerald-500',
    apache: 'bg-orange-500',
    openlitespeed: 'bg-violet-500',
    lighttpd: 'bg-sky-500',
};

const tone = computed(() => tones[props.engine] ?? tones.apache);
const dot = computed(() => dots[props.engine] ?? dots.apache);
</script>

<template>
    <span
        class="inline-flex items-center gap-1.5 rounded-full px-2.5 py-1 text-[11px] font-medium ring-1 ring-inset"
        :class="tone"
    >
        <span class="h-1.5 w-1.5 rounded-full" :class="dot" />
        {{ label }}
    </span>
</template>
