<script setup lang="ts">
import { computed } from 'vue';
import PanelSection from '@/components/ui/PanelSection.vue';
import AppLayout from '@/layouts/AppLayout.vue';

const props = defineProps<{
    website: { id: number; domain: string };
    days: number;
    series: Array<{ at: string | null; cpu: number; memory: number; disk: number }>;
    topSites: Array<{ id: number; domain: string; cpu: number; memoryMb: number; diskMb: number }>;
}>();

const width = 640;
const height = 160;

const points = computed<string>(() => {
    if (props.series.length === 0) {
        return '';
    }

    const peak = Math.max(1, ...props.series.map((point) => point.cpu));

    return props.series
        .map((point, index) => {
            const x = props.series.length === 1 ? 0 : (index / (props.series.length - 1)) * width;
            const y = height - (point.cpu / peak) * (height - 12) - 6;

            return `${x.toFixed(1)},${y.toFixed(1)}`;
        })
        .join(' ');
});

const latest = computed(() => (props.series.length === 0 ? null : props.series[props.series.length - 1]));
const peak = computed(() => (props.series.length === 0 ? 0 : Math.max(...props.series.map((point) => point.cpu))));
</script>

<template>
    <AppLayout :title="`${website.domain} usage`" subtitle="CPU, memory and disk samples. The last 7 days are kept.">
        <PanelSection title="CPU" :badge="`${series.length} sample(s)`">
            <div class="mb-3 flex flex-wrap gap-4 text-[12px] text-slate-600">
                <span>Last: <strong class="text-slate-900">{{ latest ? latest.cpu.toFixed(1) : '0' }}%</strong></span>
                <span>Peak: <strong class="text-slate-900">{{ peak.toFixed(1) }}%</strong></span>
                <span>Disk: <strong class="text-slate-900">{{ latest ? latest.disk : 0 }} MB</strong></span>
                <span>Window: <strong class="text-slate-900">{{ days }} day(s)</strong></span>
            </div>

            <svg v-if="points" :viewBox="`0 0 ${width} ${height}`" class="h-40 w-full rounded border border-[#eef1f4] bg-slate-50">
                <polyline :points="points" fill="none" stroke="#2a87ba" stroke-width="2" />
            </svg>
            <p v-else class="py-6 text-center text-[12.5px] text-slate-500">No sample yet. The monitor writes one every hour.</p>
        </PanelSection>

        <PanelSection title="Busiest sites" :badge="`${topSites.length}`">
            <ul class="divide-y divide-[#eef1f4] text-[12.5px]">
                <li v-for="site in topSites" :key="site.id" class="flex items-center justify-between gap-2 py-2">
                    <a :href="`/websites/${site.id}/performance`" class="font-medium text-[#1d6f9d] hover:underline">{{ site.domain }}</a>
                    <span class="text-slate-600">{{ site.cpu.toFixed(1) }}% · {{ site.memoryMb }} MB RAM · {{ site.diskMb }} MB disk</span>
                </li>
            </ul>
            <p v-if="topSites.length === 0" class="py-4 text-[12.5px] text-slate-500">No site yet.</p>
        </PanelSection>
    </AppLayout>
</template>
