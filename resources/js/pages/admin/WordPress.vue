<script setup lang="ts">
import { router } from '@inertiajs/vue3';
import { ref } from 'vue';
import Icon from '@/components/ui/Icon.vue';
import PanelSection from '@/components/ui/PanelSection.vue';
import AppLayout from '@/layouts/AppLayout.vue';

interface SummaryRow {
    id: number;
    website: string | null;
    status: string;
    core: string | null;
    plugins: number;
    issues: string[];
    checked: string | null;
}

const props = defineProps<{
    summary: { sites: number; outdated: number; plugins: number; rows: SummaryRow[] };
    sites: Array<{ id: number; domain: string }>;
}>();

const site = ref<string>(String(props.sites[0]?.id ?? ''));

function auditAll(): void {
    router.post('/admin/wordpress/audit', {}, { preserveScroll: true });
}

function auditOne(): void {
    if (site.value === '') {
        return;
    }

    router.post('/admin/wordpress/audit', { website: site.value }, { preserveScroll: true });
}
</script>

<template>
    <AppLayout
        title="WordPress versions"
        subtitle="One row per site with the core version and the plugins that need an update."
    >
        <template #actions>
            <button
                type="button"
                class="inline-flex items-center gap-1.5 rounded border border-[#1d6f9d] bg-gradient-to-b from-[#3d9ccd] to-[#2a87ba] px-3 py-1.5 text-[12px] font-semibold text-white shadow-sm"
                @click="auditAll"
            >
                <Icon name="play" :size="14" />
                Read every site
            </button>
        </template>

        <div class="mb-4 grid gap-3 sm:grid-cols-3">
            <div class="rounded-md border border-[#c9d4de] bg-white px-4 py-3">
                <p class="text-[11px] tracking-wide text-slate-500 uppercase">Sites read</p>
                <p class="mt-1 text-[20px] font-semibold text-[#1d3d52]">{{ summary.sites }}</p>
            </div>
            <div class="rounded-md border border-[#c9d4de] bg-white px-4 py-3">
                <p class="text-[11px] tracking-wide text-slate-500 uppercase">Need an update</p>
                <p class="mt-1 text-[20px] font-semibold text-[#1d3d52]">{{ summary.outdated }}</p>
            </div>
            <div class="rounded-md border border-[#c9d4de] bg-white px-4 py-3">
                <p class="text-[11px] tracking-wide text-slate-500 uppercase">Plugins seen</p>
                <p class="mt-1 text-[20px] font-semibold text-[#1d3d52]">{{ summary.plugins }}</p>
            </div>
        </div>

        <PanelSection title="Read one site" badge="wp-cli">
            <div class="flex flex-wrap items-end gap-2">
                <select v-model="site" class="rounded border border-slate-300 bg-white px-2.5 py-1.5 text-[12.5px] text-slate-700">
                    <option value="">Choose a site</option>
                    <option v-for="item in sites" :key="item.id" :value="String(item.id)">{{ item.domain }}</option>
                </select>
                <button
                    type="button"
                    class="rounded border border-slate-300 bg-white px-3 py-1.5 text-[12px] font-medium text-slate-700"
                    @click="auditOne"
                >
                    Queue the read
                </button>
            </div>
            <p class="mt-2 text-[11.5px] text-slate-500">
                The read is a host task. Without root it waits in the host task list with its command.
            </p>
        </PanelSection>

        <PanelSection title="Sites" :badge="`${summary.rows.length}`">
            <div class="-mx-4 -my-4 overflow-x-auto">
                <table class="w-full text-left text-[12.5px]">
                    <thead class="border-b border-[#e0e6ec] bg-[#f7f9fb] text-[11px] tracking-wide text-slate-500 uppercase">
                        <tr>
                            <th class="px-4 py-2 font-semibold">Site</th>
                            <th class="px-3 py-2 font-semibold">Core</th>
                            <th class="px-3 py-2 font-semibold">Plugins</th>
                            <th class="px-3 py-2 font-semibold">Needs</th>
                            <th class="px-4 py-2 font-semibold">Read</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-[#eef1f4]">
                        <tr v-for="row in summary.rows" :key="row.id" class="align-top hover:bg-[#f5f9fc]">
                            <td class="px-4 py-2.5 font-medium text-slate-800">
                                <a :href="`/websites/${row.id}`" class="hover:text-[#1b7fb8] hover:underline">{{ row.website ?? 'site' }}</a>
                                <p class="text-[10.5px] text-slate-400">{{ row.status }}</p>
                            </td>
                            <td class="px-3 py-2.5 text-slate-700">{{ row.core ?? 'not known' }}</td>
                            <td class="px-3 py-2.5 text-slate-700">{{ row.plugins }}</td>
                            <td class="px-3 py-2.5">
                                <span v-if="row.issues.length === 0" class="text-emerald-700">Up to date</span>
                                <ul v-else class="space-y-0.5 text-slate-600">
                                    <li v-for="(issue, index) in row.issues" :key="index">{{ issue }}</li>
                                </ul>
                            </td>
                            <td class="px-4 py-2.5 text-[11.5px] text-slate-500">{{ row.checked ?? 'never' }}</td>
                        </tr>
                        <tr v-if="summary.rows.length === 0">
                            <td colspan="5" class="px-4 py-6 text-center text-[12px] text-slate-500">
                                No site was read yet. Use "Read every site" to queue the first read.
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>
        </PanelSection>
    </AppLayout>
</template>
