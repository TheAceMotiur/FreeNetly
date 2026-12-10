<script setup lang="ts">
import { router } from '@inertiajs/vue3';
import Icon from '@/components/ui/Icon.vue';
import PanelSection from '@/components/ui/PanelSection.vue';
import AppLayout from '@/layouts/AppLayout.vue';

const props = defineProps<{
    server: {
        host: string;
        os: string;
        php: string;
        load: { '1': number; '5': number; '15': number } | null;
        memory: { total_mb: number; free_mb: number; used_percent: number } | null;
        disk: { total_gb: number; free_gb: number; used_percent: number } | null;
        uptime: string | null;
        checkedAt: string;
    };
    services: Array<{ key: string; label: string; installed: boolean; path: string | null }>;
    patches: {
        available: boolean;
        rebootRequired: boolean;
        pending: number | null;
        security: number | null;
        kernel: string;
        unattended: string | null;
        checkedAt: string;
    };
}>();

function restart(service: string): void {
    if (!window.confirm(`Restart ${service}?`)) {
        return;
    }

    router.post('/admin/health/restart', { service }, { preserveScroll: true });
}

function barClass(percent: number): string {
    return percent >= 90 ? 'bg-rose-500' : percent >= 75 ? 'bg-amber-500' : 'bg-emerald-500';
}
</script>

<template>
    <AppLayout title="Server health" :subtitle="`${server.host} · ${server.os} · PHP ${server.php}`">
        <div class="mb-4 grid gap-3 sm:grid-cols-3">
            <div class="rounded-md border border-[#c9d4de] bg-white p-4">
                <p class="text-[11px] tracking-wide text-slate-500 uppercase">Load (1 / 5 / 15 min)</p>
                <p class="mt-1 text-[18px] font-semibold text-[#1d3d52]">
                    {{ server.load ? `${server.load['1'].toFixed(2)} / ${server.load['5'].toFixed(2)} / ${server.load['15'].toFixed(2)}` : 'Not available' }}
                </p>
            </div>
            <div class="rounded-md border border-[#c9d4de] bg-white p-4">
                <p class="text-[11px] tracking-wide text-slate-500 uppercase">Memory</p>
                <template v-if="server.memory">
                    <p class="mt-1 text-[18px] font-semibold text-[#1d3d52]">{{ server.memory.used_percent }}%</p>
                    <p class="text-[11.5px] text-slate-500">{{ server.memory.free_mb }} MB free of {{ server.memory.total_mb }} MB</p>
                </template>
                <p v-else class="mt-1 text-[12.5px] text-slate-500">Not available on this host</p>
            </div>
            <div class="rounded-md border border-[#c9d4de] bg-white p-4">
                <p class="text-[11px] tracking-wide text-slate-500 uppercase">Disk</p>
                <template v-if="server.disk">
                    <p class="mt-1 text-[18px] font-semibold text-[#1d3d52]">{{ server.disk.used_percent }}%</p>
                    <p class="text-[11.5px] text-slate-500">{{ server.disk.free_gb }} GB free of {{ server.disk.total_gb }} GB</p>
                    <div class="mt-2 h-1.5 rounded bg-slate-100">
                        <div class="h-1.5 rounded" :class="barClass(server.disk.used_percent)" :style="{ width: `${server.disk.used_percent}%` }" />
                    </div>
                </template>
                <p v-else class="mt-1 text-[12.5px] text-slate-500">Not available on this host</p>
            </div>
        </div>

        <PanelSection
            title="Updates and reboot"
            :badge="patches.rebootRequired ? 'reboot needed' : patches.available ? 'checked' : 'not on this host'"
        >
            <div v-if="patches.available" class="grid gap-3 text-[12.5px] text-slate-600 sm:grid-cols-3">
                <p>Pending packages: <strong class="text-slate-800">{{ patches.pending ?? 'unknown' }}</strong></p>
                <p>Security updates: <strong class="text-slate-800">{{ patches.security ?? 'unknown' }}</strong></p>
                <p>
                    Reboot:
                    <strong :class="patches.rebootRequired ? 'text-rose-600' : 'text-slate-800'">
                        {{ patches.rebootRequired ? 'needed' : 'not needed' }}
                    </strong>
                </p>
            </div>
            <p v-else class="text-[12.5px] text-slate-500">
                The patch state is read on a Linux host only.
            </p>
            <p class="mt-2 font-mono text-[11px] text-slate-400">
                kernel {{ patches.kernel }} · read {{ patches.checkedAt }}
            </p>
            <p v-if="patches.unattended" class="mt-1 truncate font-mono text-[10.5px] text-slate-400">
                {{ patches.unattended }}
            </p>
        </PanelSection>

        <PanelSection title="Services on this host" :badge="`${services.length} found`">
            <ul class="divide-y divide-[#eef1f4] text-[12.5px]">
                <li v-for="service in services" :key="service.key" class="flex flex-wrap items-center justify-between gap-2 py-2.5">
                    <div>
                        <p class="font-medium text-slate-800">{{ service.label }}</p>
                        <p class="font-mono text-[11px] text-slate-500">{{ service.path ?? service.key }}</p>
                    </div>
                    <button
                        type="button"
                        class="inline-flex items-center gap-1.5 rounded border border-slate-300 bg-white px-2.5 py-1 text-[11.5px] font-medium text-slate-700 hover:bg-slate-50"
                        @click="restart(service.key)"
                    >
                        <Icon name="play" :size="12" />
                        Restart
                    </button>
                </li>
            </ul>
            <p v-if="services.length === 0" class="py-4 text-[12.5px] text-slate-500">No hosting service was found on PATH.</p>
            <p class="mt-3 text-[11px] text-slate-400">Read at {{ server.checkedAt }}. A restart is a host task, so a root worker must run it.</p>
            <p v-if="server.uptime" class="text-[11px] text-slate-400">Uptime {{ server.uptime }}</p>
        </PanelSection>
    </AppLayout>
</template>
