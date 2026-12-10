<script setup lang="ts">
import { router, useForm, usePage } from '@inertiajs/vue3';
import { computed, ref } from 'vue';
import FormField from '@/components/ui/FormField.vue';
import Icon from '@/components/ui/Icon.vue';
import PanelSection from '@/components/ui/PanelSection.vue';
import AppLayout from '@/layouts/AppLayout.vue';

interface TransferRow {
    id: number;
    account: string | null;
    target: string | null;
    parts: string[];
    status: string;
    at: string | null;
}

const props = defineProps<{
    transfers: TransferRow[];
    accounts: Array<{ id: number; label: string }>;
    servers: Array<{ id: number; name: string; hostname: string }>;
    parts: string[];
}>();

const inputClass =
    'w-full rounded-lg border border-slate-300 bg-white px-3 py-2 text-[13px] text-slate-900 shadow-sm outline-none transition placeholder:text-slate-400 focus:border-[#2a87ba] focus:ring-2 focus:ring-[#2a87ba]/20';

const form = useForm({
    account: '',
    server_id: '',
    mode: 'live',
    parts: [...props.parts],
});

const page = usePage<{ flash?: { dryRun?: string[] } }>();
const plan = computed(() => page.props.flash?.dryRun ?? []);

function togglePart(part: string): void {
    form.parts = form.parts.includes(part) ? form.parts.filter((item) => item !== part) : [...form.parts, part];
}

function submit(dryRun: boolean): void {
    if (form.account === '' || form.server_id === '') {
        return;
    }

    form.transform((data) => ({
        server_id: data.server_id,
        mode: data.mode,
        parts: data.parts,
        dry_run: dryRun,
    })).post(`/admin/users/${form.account}/transfer`, {
        preserveScroll: true,
        onSuccess: () => {
            form.transform((data) => data);
        },
    });
}

function verify(row: TransferRow): void {
    router.post(`/admin/transfers/${row.id}/verify`, {}, { preserveScroll: true });
}

function complete(row: TransferRow): void {
    if (!window.confirm(`Finish the move of ${row.account}? The account switches server.`)) {
        return;
    }

    router.post(`/admin/transfers/${row.id}/complete`, {}, { preserveScroll: true });
}

function cancel(row: TransferRow): void {
    if (!window.confirm('Cancel this move? Nothing is removed.')) {
        return;
    }

    router.post(`/admin/transfers/${row.id}/cancel`, {}, { preserveScroll: true });
}

function tone(status: string): string {
    return status === 'done'
        ? 'bg-emerald-50 text-emerald-700'
        : status === 'cancelled'
          ? 'bg-slate-100 text-slate-600'
          : 'bg-amber-50 text-amber-800';
}
</script>

<template>
    <AppLayout
        title="Account moves"
        subtitle="Copy one account to another server. The account stays where it is until you finish the move."
    >
        <PanelSection title="Plan a move">
            <form class="grid gap-3 sm:grid-cols-3" @submit.prevent="submit(false)">
                <FormField label="Account" :error="form.errors.account">
                    <select v-model="form.account" :class="inputClass">
                        <option value="">Choose an account</option>
                        <option v-for="account in accounts" :key="account.id" :value="String(account.id)">
                            {{ account.label }}
                        </option>
                    </select>
                </FormField>
                <FormField label="To server" :error="form.errors.server_id">
                    <select v-model="form.server_id" :class="inputClass">
                        <option value="">Choose a server</option>
                        <option v-for="server in servers" :key="server.id" :value="String(server.id)">
                            {{ server.name }} ({{ server.hostname }})
                        </option>
                    </select>
                </FormField>
                <FormField label="Mode" :error="form.errors.mode">
                    <select v-model="form.mode" :class="inputClass">
                        <option value="live">Live copy</option>
                        <option value="offline">Offline copy</option>
                    </select>
                </FormField>

                <div class="sm:col-span-3">
                    <p class="mb-1 text-[11.5px] font-medium text-slate-600">Parts to copy</p>
                    <div class="flex flex-wrap gap-3 text-[12.5px] text-slate-700">
                        <label v-for="part in parts" :key="part" class="flex items-center gap-1.5">
                            <input
                                type="checkbox"
                                class="h-3.5 w-3.5 rounded border-slate-300"
                                :checked="form.parts.includes(part)"
                                @change="togglePart(part)"
                            />
                            {{ part }}
                        </label>
                    </div>
                </div>

                <div class="flex flex-wrap gap-2 sm:col-span-3">
                    <button
                        type="button"
                        class="rounded border border-slate-300 bg-white px-3 py-1.5 text-[12px] font-medium text-slate-700"
                        @click="submit(true)"
                    >
                        Plan only
                    </button>
                    <button
                        type="submit"
                        :disabled="form.processing"
                        class="inline-flex items-center gap-1.5 rounded border border-[#1d6f9d] bg-gradient-to-b from-[#3d9ccd] to-[#2a87ba] px-3 py-1.5 text-[12px] font-semibold text-white disabled:opacity-60"
                    >
                        <Icon name="play" :size="14" />
                        Start the move
                    </button>
                </div>
            </form>

            <div v-if="plan.length > 0" class="mt-3 rounded border border-sky-200 bg-sky-50 px-3 py-2">
                <p class="text-[11.5px] font-semibold text-sky-900">Nothing ran. These steps would run:</p>
                <ul class="mt-1 space-y-0.5 font-mono text-[10.5px] break-all text-sky-800">
                    <li v-for="(line, index) in plan" :key="index">{{ line }}</li>
                </ul>
            </div>
        </PanelSection>

        <PanelSection title="Moves" :badge="`${transfers.length}`">
            <div class="-mx-4 -my-4 overflow-x-auto">
                <table class="w-full text-left text-[12.5px]">
                    <thead class="border-b border-[#e0e6ec] bg-[#f7f9fb] text-[11px] tracking-wide text-slate-500 uppercase">
                        <tr>
                            <th class="px-4 py-2 font-semibold">Account</th>
                            <th class="px-3 py-2 font-semibold">To</th>
                            <th class="px-3 py-2 font-semibold">Parts</th>
                            <th class="px-3 py-2 font-semibold">Status</th>
                            <th class="px-4 py-2 text-right font-semibold">Actions</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-[#eef1f4]">
                        <tr v-for="row in transfers" :key="row.id" class="align-top hover:bg-[#f5f9fc]">
                            <td class="px-4 py-2.5 font-medium text-slate-800">
                                #{{ row.id }} {{ row.account }}
                                <p class="text-[10.5px] text-slate-400">{{ row.at }}</p>
                            </td>
                            <td class="px-3 py-2.5 text-slate-700">{{ row.target }}</td>
                            <td class="px-3 py-2.5 font-mono text-[11px] text-slate-600">{{ row.parts.join(', ') }}</td>
                            <td class="px-3 py-2.5">
                                <span class="rounded px-1.5 py-0.5 text-[10.5px] font-medium" :class="tone(row.status)">
                                    {{ row.status }}
                                </span>
                            </td>
                            <td class="px-4 py-2.5 text-right">
                                <div class="flex flex-wrap justify-end gap-1">
                                    <button
                                        v-if="row.status !== 'done' && row.status !== 'cancelled'"
                                        type="button"
                                        class="rounded border border-slate-300 bg-white px-2 py-1 text-[11.5px] text-slate-700"
                                        @click="verify(row)"
                                    >
                                        Check
                                    </button>
                                    <button
                                        v-if="row.status !== 'done' && row.status !== 'cancelled'"
                                        type="button"
                                        class="rounded border border-[#1d6f9d] bg-white px-2 py-1 text-[11.5px] font-medium text-[#1d6f9d]"
                                        @click="complete(row)"
                                    >
                                        Finish
                                    </button>
                                    <button
                                        v-if="row.status !== 'done' && row.status !== 'cancelled'"
                                        type="button"
                                        class="rounded border border-rose-200 bg-white px-2 py-1 text-[11.5px] text-rose-600"
                                        @click="cancel(row)"
                                    >
                                        Cancel
                                    </button>
                                </div>
                            </td>
                        </tr>
                        <tr v-if="transfers.length === 0">
                            <td colspan="5" class="px-4 py-6 text-center text-[12px] text-slate-500">
                                No move yet. Plan one above to see the steps first.
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>
        </PanelSection>
    </AppLayout>
</template>
