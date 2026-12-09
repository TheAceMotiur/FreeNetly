<script setup lang="ts">
import { router } from '@inertiajs/vue3';
import { computed, ref } from 'vue';
import Icon from '@/components/ui/Icon.vue';
import PanelSection from '@/components/ui/PanelSection.vue';
import AppLayout from '@/layouts/AppLayout.vue';
import type { ActivityEntry, Pagination } from '@/types/panel';

const props = defineProps<{
    entries: ActivityEntry[];
    filters: { q: string; action: string; from: string; to: string };
    actions: string[];
    retentionDays: number;
    pagination: Pagination;
}>();

const q = ref(props.filters.q);
const action = ref(props.filters.action);
const from = ref(props.filters.from);
const to = ref(props.filters.to);

const filterClass =
    'rounded border border-[#d8e0e7] bg-[#fbfcfd] px-2.5 py-1.5 text-[12px] text-slate-700 outline-none focus:border-[#2a87ba] focus:bg-white';

function params(): Record<string, string> {
    const values: Record<string, string> = {};

    if (q.value.trim() !== '') {
        values.q = q.value.trim();
    }

    if (action.value !== '') {
        values.action = action.value;
    }

    if (from.value !== '') {
        values.from = from.value;
    }

    if (to.value !== '') {
        values.to = to.value;
    }

    return values;
}

function apply(): void {
    router.get('/admin/activity', params(), {
        preserveState: true,
        preserveScroll: true,
        replace: true,
    });
}

function reset(): void {
    q.value = '';
    action.value = '';
    from.value = '';
    to.value = '';
    apply();
}

function visitPage(page: number): void {
    router.get('/admin/activity', { ...params(), page: String(page) }, {
        preserveState: true,
        preserveScroll: true,
        replace: true,
    });
}

const exportUrl = computed(() => {
    const query = new URLSearchParams(params()).toString();

    return `/admin/activity/export${query === '' ? '' : `?${query}`}`;
});
</script>

<template>
    <AppLayout
        title="Activity"
        subtitle="Every change made through the panel, with the account that made it."
    >
        <template #actions>
            <a
                :href="exportUrl"
                class="inline-flex items-center gap-1.5 rounded border border-[#c2ccd5] bg-white px-3 py-1.5 text-[12px] font-semibold text-slate-700 shadow-sm transition hover:border-[#9fb1c0] hover:text-[#156c9b]"
            >
                <Icon name="file" :size="14" />
                Export CSV
            </a>
        </template>

        <PanelSection title="Audit trail" :badge="`${pagination.total} entries`">
            <form class="mb-3 flex flex-wrap items-end gap-2" @submit.prevent="apply">
                <label class="flex min-w-[180px] flex-1 flex-col gap-1">
                    <span class="text-[11px] font-medium text-slate-500">Account or text</span>
                    <input v-model="q" type="search" :class="filterClass" placeholder="e.g. maya@" />
                </label>
                <label class="flex flex-col gap-1">
                    <span class="text-[11px] font-medium text-slate-500">Action</span>
                    <select v-model="action" :class="filterClass" @change="apply">
                        <option value="">All actions</option>
                        <option v-for="name in actions" :key="name" :value="name">{{ name }}</option>
                    </select>
                </label>
                <label class="flex flex-col gap-1">
                    <span class="text-[11px] font-medium text-slate-500">From</span>
                    <input v-model="from" type="date" :class="filterClass" />
                </label>
                <label class="flex flex-col gap-1">
                    <span class="text-[11px] font-medium text-slate-500">To</span>
                    <input v-model="to" type="date" :class="filterClass" />
                </label>
                <button
                    type="submit"
                    class="rounded border border-[#1d6f9d] bg-gradient-to-b from-[#3d9ccd] to-[#2a87ba] px-3 py-1.5 text-[12px] font-semibold text-white shadow-sm transition hover:from-[#46a6d7] hover:to-[#2f91c5]"
                >
                    Filter
                </button>
                <button
                    type="button"
                    class="rounded border border-slate-300 px-3 py-1.5 text-[12px] font-medium text-slate-600 transition hover:bg-slate-50"
                    @click="reset"
                >
                    Reset
                </button>
            </form>

            <div v-if="entries.length === 0" class="py-8 text-center text-[12.5px] text-slate-500">
                No entry matches these filters.
            </div>

            <div v-else class="-mx-4 -my-4 overflow-x-auto">
                <table class="w-full text-left text-[12.5px]">
                    <thead class="border-b border-[#e0e6ec] bg-[#f7f9fb] text-[11px] tracking-wide text-slate-500 uppercase">
                        <tr>
                            <th class="px-4 py-2 font-semibold">When</th>
                            <th class="px-3 py-2 font-semibold">Account</th>
                            <th class="px-3 py-2 font-semibold">Action</th>
                            <th class="px-3 py-2 font-semibold">What changed</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-[#eef1f4]">
                        <tr v-for="entry in entries" :key="entry.id" class="hover:bg-[#f5f9fc]">
                            <td class="px-4 py-2.5 whitespace-nowrap text-slate-500">
                                {{ entry.createdAt }}
                                <span class="block text-[11px] text-slate-400">{{ entry.timeAgo }}</span>
                            </td>
                            <td class="px-3 py-2.5 font-mono text-[11.5px] text-slate-600">{{ entry.actor }}</td>
                            <td class="px-3 py-2.5">
                                <span class="rounded bg-[#eaf5fc] px-1.5 py-0.5 font-mono text-[10.5px] text-[#156c9b]">
                                    {{ entry.action }}
                                </span>
                            </td>
                            <td class="px-3 py-2.5 text-slate-700">{{ entry.description }}</td>
                        </tr>
                    </tbody>
                </table>
            </div>

            <div class="mt-3 flex flex-wrap items-center justify-between gap-2 text-[11.5px] text-slate-500">
                <p>
                    Showing {{ pagination.from ?? 0 }}–{{ pagination.to ?? 0 }} of
                    {{ pagination.total }}. Entries older than {{ retentionDays }} days are removed
                    by the daily prune.
                </p>
                <div class="flex items-center gap-1.5">
                    <button
                        type="button"
                        class="rounded border border-slate-300 px-2.5 py-1 font-medium text-slate-600 transition hover:bg-slate-50 disabled:opacity-40"
                        :disabled="pagination.page <= 1"
                        @click="visitPage(pagination.page - 1)"
                    >
                        Previous
                    </button>
                    <span>Page {{ pagination.page }} of {{ pagination.lastPage }}</span>
                    <button
                        type="button"
                        class="rounded border border-slate-300 px-2.5 py-1 font-medium text-slate-600 transition hover:bg-slate-50 disabled:opacity-40"
                        :disabled="pagination.page >= pagination.lastPage"
                        @click="visitPage(pagination.page + 1)"
                    >
                        Next
                    </button>
                </div>
            </div>
        </PanelSection>
    </AppLayout>
</template>
