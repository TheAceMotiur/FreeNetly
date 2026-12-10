<script setup lang="ts">
import { router, useForm } from '@inertiajs/vue3';
import PanelSection from '@/components/ui/PanelSection.vue';
import AppLayout from '@/layouts/AppLayout.vue';

const props = defineProps<{
    servers: Array<{
        id: number;
        name: string;
        hostname: string;
        isDefault: boolean;
        roles: string[];
        accounts: number;
        maxAccounts: number | null;
        lastSeen: string | null;
        workerInstalledAt: string | null;
        capacity: { disk_free_mb?: number | null; disk_total_mb?: number | null } | null;
        pendingTasks: number;
    }>;
    roles: string[];
}>();

function worker(id: number): void {
    router.post(`/admin/servers/${id}/worker`, {}, { preserveScroll: true });
}

function ping(id: number): void {
    router.post(`/admin/servers/${id}/ping`, {}, { preserveScroll: true });
}

const roleForms = props.servers.reduce<Record<number, ReturnType<typeof useForm<{ roles: string[] }>>>>((carry, server) => {
    carry[server.id] = useForm({ roles: [...server.roles] });
    return carry;
}, {});

function saveRoles(id: number): void {
    roleForms[id]?.put(`/admin/servers/${id}/roles`, { preserveScroll: true });
}
</script>

<template>
    <AppLayout title="Provisioning" subtitle="Worker state, roles and capacity for every server.">
        <PanelSection title="Servers" :badge="`${servers.length} total`">
            <div class="grid gap-3 lg:grid-cols-2">
                <div v-for="server in servers" :key="server.id" class="rounded-md border border-[#d7e0e7] bg-white p-4">
                    <div class="flex items-start justify-between gap-2">
                        <div>
                            <p class="text-[13px] font-semibold text-slate-800">{{ server.name }}</p>
                            <p class="font-mono text-[11px] text-slate-500">{{ server.hostname }}</p>
                        </div>
                        <span v-if="server.isDefault" class="rounded bg-sky-50 px-2 py-0.5 text-[10.5px] font-semibold text-sky-700">default</span>
                    </div>
                    <p class="mt-2 text-[11.5px] text-slate-600">
                        {{ server.accounts }} / {{ server.maxAccounts ?? '∞' }} accounts · {{ server.pendingTasks }} pending task(s)
                    </p>
                    <p class="text-[11px] text-slate-500">
                        Last read {{ server.lastSeen ?? 'never' }} · worker {{ server.workerInstalledAt ?? 'not reported' }}
                    </p>
                    <p v-if="server.capacity?.disk_free_mb" class="text-[11px] text-slate-500">
                        Disk free {{ server.capacity.disk_free_mb }} MB of {{ server.capacity.disk_total_mb ?? '?' }} MB
                    </p>

                    <form class="mt-3 flex flex-wrap items-center gap-2" @submit.prevent="saveRoles(server.id)">
                        <label v-for="role in roles" :key="role" class="inline-flex items-center gap-1 text-[11.5px] text-slate-600">
                            <input v-model="roleForms[server.id].roles" type="checkbox" :value="role" class="h-3.5 w-3.5 rounded border-slate-300" />
                            {{ role }}
                        </label>
                        <button type="submit" class="rounded border border-slate-300 bg-white px-2 py-1 text-[11px]">Save roles</button>
                    </form>

                    <div class="mt-2 flex gap-2">
                        <button type="button" class="rounded border border-slate-300 bg-white px-2 py-1 text-[11px]" @click="worker(server.id)">Install worker</button>
                        <button type="button" class="rounded border border-slate-300 bg-white px-2 py-1 text-[11px]" @click="ping(server.id)">Read capacity</button>
                    </div>
                </div>
            </div>
            <p v-if="servers.length === 0" class="py-4 text-[12.5px] text-slate-500">No server yet. Add one on the Servers page.</p>
        </PanelSection>
    </AppLayout>
</template>
