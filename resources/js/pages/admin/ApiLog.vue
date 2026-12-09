<script setup lang="ts">
import { router } from '@inertiajs/vue3';
import PanelSection from '@/components/ui/PanelSection.vue';
import AppLayout from '@/layouts/AppLayout.vue';
import type { ApiCallRow } from '@/types/panel';

const props = defineProps<{
    calls: ApiCallRow[];
    summary: { today: number; failed: number; tokens: number };
    filter: string | null;
}>();

const filters = [
    { key: '', label: 'All' },
    { key: '200', label: '200' },
    { key: '401', label: '401' },
    { key: '403', label: '403' },
    { key: '422', label: '422' },
];

function changeFilter(key: string): void {
    router.get('/admin/api-log', key === '' ? {} : { status: key }, { preserveState: true, replace: true });
}

function tone(status: number): string {
    return status < 300 ? 'bg-emerald-50 text-emerald-700' : status < 500 ? 'bg-amber-50 text-amber-800' : 'bg-rose-50 text-rose-700';
}
</script>

<template>
    <AppLayout
        title="API log"
        subtitle="Every call the REST API and the WHM-compatible API answered, with its token and address."
    >
        <div class="mb-4 grid gap-3 sm:grid-cols-3">
            <div class="rounded-md border border-[#c9d4de] bg-white px-4 py-3">
                <p class="text-[11px] tracking-wide text-slate-500 uppercase">Calls today</p>
                <p class="mt-1 text-[20px] font-semibold text-[#1d3d52]">{{ summary.today }}</p>
            </div>
            <div class="rounded-md border border-[#c9d4de] bg-white px-4 py-3">
                <p class="text-[11px] tracking-wide text-slate-500 uppercase">Errors (24 h)</p>
                <p class="mt-1 text-[20px] font-semibold text-[#1d3d52]">{{ summary.failed }}</p>
            </div>
            <div class="rounded-md border border-[#c9d4de] bg-white px-4 py-3">
                <p class="text-[11px] tracking-wide text-slate-500 uppercase">Tokens used</p>
                <p class="mt-1 text-[20px] font-semibold text-[#1d3d52]">{{ summary.tokens }}</p>
            </div>
        </div>

        <PanelSection title="Calls" :badge="`${calls.length} shown`">
            <div class="mb-3 flex flex-wrap gap-1.5">
                <button
                    v-for="item in filters"
                    :key="item.key"
                    type="button"
                    class="rounded border px-2.5 py-1 text-[11.5px] font-medium transition"
                    :class="
                        (filter ?? '') === item.key
                            ? 'border-[#2a87ba] bg-[#e8f4fb] text-[#1d6f9d]'
                            : 'border-slate-300 bg-white text-slate-600 hover:bg-slate-50'
                    "
                    @click="changeFilter(item.key)"
                >
                    {{ item.label }}
                </button>
            </div>

            <div class="-mx-4 -my-4 overflow-x-auto">
                <table class="w-full text-left text-[12.5px]">
                    <thead class="border-b border-[#e0e6ec] bg-[#f7f9fb] text-[11px] tracking-wide text-slate-500 uppercase">
                        <tr>
                            <th class="px-4 py-2 font-semibold">When</th>
                            <th class="px-3 py-2 font-semibold">Call</th>
                            <th class="px-3 py-2 font-semibold">Status</th>
                            <th class="px-3 py-2 font-semibold">Token</th>
                            <th class="px-4 py-2 font-semibold">Address</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-[#eef1f4]">
                        <tr v-for="call in calls" :key="call.id" class="hover:bg-[#f5f9fc]">
                            <td class="px-4 py-2 text-[11.5px] text-slate-500">{{ call.at }}</td>
                            <td class="px-3 py-2 font-mono text-[11px] text-slate-700">
                                {{ call.method }} {{ call.path }}
                            </td>
                            <td class="px-3 py-2">
                                <span class="rounded px-1.5 py-0.5 text-[10.5px] font-semibold" :class="tone(call.status)">
                                    {{ call.status }}
                                </span>
                            </td>
                            <td class="px-3 py-2 text-slate-600">
                                {{ call.token ?? '—' }}
                                <p v-if="call.account" class="text-[11px] text-slate-400">{{ call.account }}</p>
                            </td>
                            <td class="px-4 py-2 font-mono text-[11px] text-slate-500">{{ call.ip ?? '—' }}</td>
                        </tr>
                        <tr v-if="calls.length === 0">
                            <td colspan="5" class="px-4 py-6 text-center text-[12px] text-slate-500">
                                No API call yet. A WHMCS test connection or a REST call appears here.
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>
        </PanelSection>
    </AppLayout>
</template>
