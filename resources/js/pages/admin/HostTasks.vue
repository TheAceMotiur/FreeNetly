<script setup lang="ts">
import { router } from '@inertiajs/vue3';
import Icon from '@/components/ui/Icon.vue';
import PanelSection from '@/components/ui/PanelSection.vue';
import AppLayout from '@/layouts/AppLayout.vue';
import type { HostTaskRow } from '@/types/panel';

const props = defineProps<{
    tasks: HostTaskRow[];
    filter: string;
    counts: { pending: number; failed: number; done: number; stuck?: number };
    staleHours?: number;
    hostApply: boolean;
    isRoot: boolean;
    filterServer?: number | null;
    servers?: Array<{ id: number; name: string }>;
    worker?: { installed: boolean; command: string; cron: string };
}>();

const filters = [
    { key: '', label: 'All' },
    { key: 'pending', label: 'Pending' },
    { key: 'failed', label: 'Failed' },
    { key: 'done', label: 'Done' },
];

function changeFilter(key: string): void {
    const params: Record<string, string> = {};

    if (key !== '') {
        params.status = key;
    }

    if (props.filterServer) {
        params.server = String(props.filterServer);
    }

    router.get('/admin/host-tasks', params, { preserveState: true, replace: true });
}

function changeServer(event: Event): void {
    const value = (event.target as HTMLSelectElement).value;
    const params: Record<string, string> = {};

    if (props.filter !== '') {
        params.status = props.filter;
    }

    if (value !== '') {
        params.server = value;
    }

    router.get('/admin/host-tasks', params, { preserveState: true, replace: true });
}

function runAll(): void {
    router.post('/admin/host-tasks/run', {}, { preserveScroll: true });
}

function runOne(task: HostTaskRow): void {
    router.post(`/admin/host-tasks/${task.id}/run`, {}, { preserveScroll: true });
}

function retryOne(task: HostTaskRow): void {
    router.post(`/admin/host-tasks/${task.id}/retry`, {}, { preserveScroll: true });
}

function tone(status: string): string {
    return status === 'done'
        ? 'bg-emerald-50 text-emerald-700'
        : status === 'failed'
          ? 'bg-rose-50 text-rose-700'
          : 'bg-amber-50 text-amber-800';
}

function copy(text: string): void {
    void navigator.clipboard.writeText(text);
}
</script>

<template>
    <AppLayout
        title="Host tasks"
        subtitle="Work the panel prepared for the host: DNS zones, mail maps, certificates, crontabs and app installs."
    >
        <template #actions>
            <button
                type="button"
                class="inline-flex items-center gap-1.5 rounded border border-[#1d6f9d] bg-gradient-to-b from-[#3d9ccd] to-[#2a87ba] px-3 py-1.5 text-[12px] font-semibold text-white shadow-sm transition hover:from-[#46a6d7] hover:to-[#2f91c5]"
                @click="runAll"
            >
                <Icon name="play" :size="14" />
                Run pending now
            </button>
        </template>

        <div
            v-if="!hostApply || !isRoot"
            class="mb-4 rounded border border-amber-200 bg-amber-50 px-3 py-2 text-[12.5px] text-amber-900"
        >
            <p>
                The panel cannot change this host from here. Tasks stay pending with their exact
                command. On a root Linux host set <code class="font-mono">PANEL_APPLY_TO_HOST=true</code>
                and run <code class="font-mono">php artisan panel:host-run</code> (the scheduler does
                this every minute).
            </p>
        </div>

        <div
            v-if="worker && !worker.installed"
            class="mb-4 rounded border border-sky-200 bg-sky-50 px-3 py-2 text-[12.5px] text-sky-900"
        >
            <p>
                No worker is installed, so the schedule never runs. On a root host run
                <code class="font-mono">{{ worker.command }}</code>.
            </p>
            <p class="mt-1 font-mono text-[10.5px] break-all text-sky-800">{{ worker.cron }}</p>
        </div>

        <div
            v-if="(counts.stuck ?? 0) > 0"
            class="mb-4 rounded border border-rose-200 bg-rose-50 px-3 py-2 text-[12.5px] text-rose-800"
        >
            <p>
                <strong>{{ counts.stuck }}</strong> task(s) waited more than {{ staleHours ?? 1 }} hour(s).
                A task that waits is not done: the host has not run it.
            </p>
        </div>

        <div class="mb-4 grid gap-3 sm:grid-cols-3">
            <div class="rounded-md border border-[#c9d4de] bg-white px-4 py-3">
                <p class="text-[11px] tracking-wide text-slate-500 uppercase">Pending</p>
                <p class="mt-1 text-[20px] font-semibold text-[#1d3d52]">{{ counts.pending }}</p>
            </div>
            <div class="rounded-md border border-[#c9d4de] bg-white px-4 py-3">
                <p class="text-[11px] tracking-wide text-slate-500 uppercase">Failed</p>
                <p class="mt-1 text-[20px] font-semibold text-[#1d3d52]">{{ counts.failed }}</p>
            </div>
            <div class="rounded-md border border-[#c9d4de] bg-white px-4 py-3">
                <p class="text-[11px] tracking-wide text-slate-500 uppercase">Done</p>
                <p class="mt-1 text-[20px] font-semibold text-[#1d3d52]">{{ counts.done }}</p>
            </div>
        </div>

        <PanelSection title="Tasks" :badge="`${tasks.length} shown`">
            <div class="mb-3 flex flex-wrap items-center gap-1.5">
                <button
                    v-for="item in filters"
                    :key="item.key"
                    type="button"
                    class="rounded border px-2.5 py-1 text-[11.5px] font-medium transition"
                    :class="
                        filter === item.key
                            ? 'border-[#2a87ba] bg-[#e8f4fb] text-[#1d6f9d]'
                            : 'border-slate-300 bg-white text-slate-600 hover:bg-slate-50'
                    "
                    @click="changeFilter(item.key)"
                >
                    {{ item.label }}
                </button>
                <select
                    v-if="servers && servers.length > 0"
                    :value="filterServer ? String(filterServer) : ''"
                    class="ml-auto rounded border border-slate-300 bg-white px-2.5 py-1 text-[11.5px] text-slate-700"
                    aria-label="Filter by server"
                    @change="changeServer"
                >
                    <option value="">All servers</option>
                    <option v-for="server in servers" :key="server.id" :value="String(server.id)">
                        {{ server.name }}
                    </option>
                </select>
            </div>

            <div class="-mx-4 -my-4 overflow-x-auto">
                <table class="w-full text-left text-[12.5px]">
                    <thead class="border-b border-[#e0e6ec] bg-[#f7f9fb] text-[11px] tracking-wide text-slate-500 uppercase">
                        <tr>
                            <th class="px-4 py-2 font-semibold">Task</th>
                            <th class="px-3 py-2 font-semibold">Status</th>
                            <th class="px-3 py-2 font-semibold">Command</th>
                            <th class="px-3 py-2 font-semibold">When</th>
                            <th class="px-4 py-2 text-right font-semibold">Action</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-[#eef1f4]">
                        <tr v-for="task in tasks" :key="task.id" class="align-top hover:bg-[#f5f9fc]">
                            <td class="px-4 py-2.5">
                                <p class="font-medium text-slate-800">#{{ task.id }} {{ task.label }}</p>
                                <p class="text-[11px] text-slate-400">
                                    {{ task.kind }}
                                    <span v-if="task.website"> · {{ task.website }}</span>
                                    <span v-if="task.account"> · {{ task.account }}</span>
                                    <span v-if="task.server"> · {{ task.server }}</span>
                                </p>
                                <p v-if="task.output" class="mt-1 max-w-[420px] text-[11px] whitespace-pre-wrap text-slate-500">
                                    {{ task.output }}
                                </p>
                            </td>
                            <td class="px-3 py-2.5">
                                <span class="rounded px-1.5 py-0.5 text-[10.5px] font-medium" :class="tone(task.status)">
                                    {{ task.status }}
                                </span>
                                <p class="mt-1 text-[10.5px] text-slate-400">{{ task.attempts }} try</p>
                                <p
                                    v-if="task.status === 'pending' && task.waitingHours !== null"
                                    class="mt-0.5 text-[10.5px] font-medium"
                                    :class="(task.waitingHours ?? 0) >= (staleHours ?? 1) ? 'text-rose-600' : 'text-slate-400'"
                                >
                                    waiting {{ task.waitingHours }}h
                                </p>
                            </td>
                            <td class="px-3 py-2.5">
                                <code class="block max-w-[360px] truncate font-mono text-[11px] text-slate-600">
                                    {{ task.command }}
                                </code>
                                <button
                                    type="button"
                                    class="mt-1 text-[10.5px] font-medium text-[#1b7fb8] hover:underline"
                                    @click="copy(task.command)"
                                >
                                    Copy command
                                </button>
                            </td>
                            <td class="px-3 py-2.5 text-[11.5px] text-slate-500">
                                {{ task.ranAt ?? task.createdAt }}
                            </td>
                            <td class="px-4 py-2.5 text-right">
                                <button
                                    v-if="task.status !== 'done'"
                                    type="button"
                                    class="rounded border border-slate-300 bg-white px-2 py-1 text-[11.5px] font-medium text-slate-700 transition hover:bg-slate-50"
                                    @click="runOne(task)"
                                >
                                    Run
                                </button>
                                <button
                                    v-if="task.status === 'failed'"
                                    type="button"
                                    class="mt-1 block w-full rounded border border-[#1d6f9d] bg-white px-2 py-1 text-[11.5px] font-medium text-[#1d6f9d] transition hover:bg-[#eaf5fc]"
                                    title="Set the try count back to zero and queue the task"
                                    @click="retryOne(task)"
                                >
                                    Retry
                                </button>
                            </td>
                        </tr>
                        <tr v-if="tasks.length === 0">
                            <td colspan="5" class="px-4 py-6 text-center text-[12px] text-slate-500">
                                No host task yet. Publish a DNS zone, apply mail maps, request a
                                certificate or install an app to make one.
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>
        </PanelSection>
    </AppLayout>
</template>
