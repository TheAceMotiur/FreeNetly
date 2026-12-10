<script setup lang="ts">
import PanelSection from '@/components/ui/PanelSection.vue';
import AppLayout from '@/layouts/AppLayout.vue';

defineProps<{
    rows: Array<{ id: number; action: string; subject: string; actor: string | null; ip: string | null; at: string | null }>;
}>();
</script>

<template>
    <AppLayout title="Audit trail" subtitle="Who changed what, with the address and the time.">
        <PanelSection title="Recent actions" :badge="`${rows.length} row(s)`">
            <div class="overflow-x-auto">
                <table class="w-full text-left text-[12.5px]">
                    <thead class="text-[11px] uppercase tracking-wide text-slate-500">
                        <tr>
                            <th class="py-2 pr-3">When</th>
                            <th class="py-2 pr-3">Actor</th>
                            <th class="py-2 pr-3">Action</th>
                            <th class="py-2 pr-3">Subject</th>
                            <th class="py-2">IP</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-[#eef1f4]">
                        <tr v-for="row in rows" :key="row.id">
                            <td class="py-2 pr-3 text-slate-500">{{ row.at ?? '—' }}</td>
                            <td class="py-2 pr-3">{{ row.actor ?? '—' }}</td>
                            <td class="py-2 pr-3 font-mono text-[11.5px] text-slate-800">{{ row.action }}</td>
                            <td class="py-2 pr-3 text-slate-600">{{ row.subject }}</td>
                            <td class="py-2 font-mono text-[11.5px] text-slate-500">{{ row.ip ?? '—' }}</td>
                        </tr>
                    </tbody>
                </table>
            </div>
            <p v-if="rows.length === 0" class="py-4 text-[12.5px] text-slate-500">No action logged yet.</p>
        </PanelSection>
    </AppLayout>
</template>
