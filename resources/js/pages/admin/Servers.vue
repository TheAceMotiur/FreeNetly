<script setup lang="ts">
import { router, useForm } from '@inertiajs/vue3';
import { ref } from 'vue';
import FormField from '@/components/ui/FormField.vue';
import Icon from '@/components/ui/Icon.vue';
import Modal from '@/components/ui/Modal.vue';
import PanelSection from '@/components/ui/PanelSection.vue';
import AppLayout from '@/layouts/AppLayout.vue';
import type { ServerRow } from '@/types/panel';

const props = defineProps<{
    servers: ServerRow[];
    summary: {
        servers: number;
        accounts: number;
        full: number;
    };
}>();

interface ServerForm {
    name: string;
    hostname: string;
    ip: string;
    max_accounts: string;
    notes: string;
    is_default: boolean;
}

const inputClass =
    'w-full rounded-lg border border-slate-300 bg-white px-3 py-2 text-[13px] text-slate-900 shadow-sm outline-none transition placeholder:text-slate-400 focus:border-[#2a87ba] focus:ring-2 focus:ring-[#2a87ba]/20';

const modalOpen = ref(false);
const editing = ref<ServerRow | null>(null);

function blank(): ServerForm {
    return {
        name: '',
        hostname: '',
        ip: '',
        max_accounts: '',
        notes: '',
        is_default: props.servers.length === 0,
    };
}

const form = useForm<ServerForm>(blank());

function openCreate(): void {
    editing.value = null;
    form.clearErrors();
    form.defaults(blank());
    form.reset();
    modalOpen.value = true;
}

function openEdit(server: ServerRow): void {
    editing.value = server;
    form.clearErrors();
    form.defaults({
        name: server.name,
        hostname: server.hostname,
        ip: server.ip ?? '',
        max_accounts: server.maxAccounts === null ? '' : String(server.maxAccounts),
        notes: server.notes ?? '',
        is_default: server.isDefault,
    });
    form.reset();
    modalOpen.value = true;
}

function submit(): void {
    const options = { preserveScroll: true, onSuccess: () => (modalOpen.value = false) };

    if (editing.value) {
        form.put(`/admin/servers/${editing.value.id}`, options);
    } else {
        form.post('/admin/servers', options);
    }
}

function remove(server: ServerRow): void {
    if (!window.confirm(`Delete the server ${server.name}?`)) {
        return;
    }

    router.delete(`/admin/servers/${server.id}`, { preserveScroll: true });
}

function usage(server: ServerRow): string {
    return `${server.accounts} of ${server.maxAccounts ?? 'no limit'} accounts`;
}
</script>

<template>
    <AppLayout
        title="Servers"
        subtitle="Machines that hold accounts. A new account lands on the default server unless you choose another one."
    >
        <template #actions>
            <button
                type="button"
                class="inline-flex items-center gap-1.5 rounded border border-[#1d6f9d] bg-gradient-to-b from-[#3d9ccd] to-[#2a87ba] px-3 py-1.5 text-[12px] font-semibold text-white shadow-sm transition hover:from-[#46a6d7] hover:to-[#2f91c5]"
                @click="openCreate"
            >
                <Icon name="plus" :size="14" />
                New server
            </button>
        </template>

        <div class="mb-4 grid gap-3 sm:grid-cols-3">
            <div class="rounded-md border border-[#c9d4de] bg-white px-4 py-3 shadow-[0_1px_2px_rgba(15,40,60,0.06)]">
                <p class="text-[11px] tracking-wide text-slate-500 uppercase">Servers</p>
                <p class="mt-1 text-[20px] font-semibold text-[#1d3d52]">{{ summary.servers }}</p>
            </div>
            <div class="rounded-md border border-[#c9d4de] bg-white px-4 py-3 shadow-[0_1px_2px_rgba(15,40,60,0.06)]">
                <p class="text-[11px] tracking-wide text-slate-500 uppercase">Accounts placed</p>
                <p class="mt-1 text-[20px] font-semibold text-[#1d3d52]">{{ summary.accounts }}</p>
            </div>
            <div class="rounded-md border border-[#c9d4de] bg-white px-4 py-3 shadow-[0_1px_2px_rgba(15,40,60,0.06)]">
                <p class="text-[11px] tracking-wide text-slate-500 uppercase">Full servers</p>
                <p class="mt-1 text-[20px] font-semibold text-[#1d3d52]">{{ summary.full }}</p>
            </div>
        </div>

        <PanelSection title="All servers" :badge="`${servers.length} total`">
            <div class="-mx-4 -my-4 overflow-x-auto">
                <table class="w-full text-left text-[12.5px]">
                    <thead class="border-b border-[#e0e6ec] bg-[#f7f9fb] text-[11px] tracking-wide text-slate-500 uppercase">
                        <tr>
                            <th class="px-4 py-2 font-semibold">Server</th>
                            <th class="px-3 py-2 font-semibold">Placement</th>
                            <th class="px-3 py-2 font-semibold">Note</th>
                            <th class="px-4 py-2 text-right font-semibold">Actions</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-[#eef1f4]">
                        <tr v-for="server in servers" :key="server.id" class="hover:bg-[#f5f9fc]">
                            <td class="px-4 py-2.5">
                                <p class="font-medium text-slate-800">
                                    {{ server.name }}
                                    <span
                                        v-if="server.isDefault"
                                        class="ml-1 rounded bg-[#e6f3fb] px-1.5 py-0.5 text-[10px] font-semibold text-[#156c9b]"
                                    >
                                        Default
                                    </span>
                                </p>
                                <p class="font-mono text-[11px] text-slate-500">
                                    {{ server.hostname }}{{ server.ip ? ` · ${server.ip}` : '' }}
                                </p>
                            </td>
                            <td class="px-3 py-2.5 text-slate-700">{{ usage(server) }}</td>
                            <td class="px-3 py-2.5 text-slate-500">{{ server.notes ?? '—' }}</td>
                            <td class="px-4 py-2.5">
                                <div class="flex items-center justify-end gap-1">
                                    <button
                                        type="button"
                                        class="rounded p-1.5 text-slate-400 transition hover:bg-slate-100 hover:text-slate-700"
                                        title="Edit server"
                                        @click="openEdit(server)"
                                    >
                                        <Icon name="pencil" :size="15" />
                                    </button>
                                    <button
                                        type="button"
                                        class="rounded p-1.5 text-slate-400 transition hover:bg-rose-50 hover:text-rose-600"
                                        title="Delete server"
                                        @click="remove(server)"
                                    >
                                        <Icon name="trash" :size="15" />
                                    </button>
                                </div>
                            </td>
                        </tr>
                    </tbody>
                </table>

                <p v-if="servers.length === 0" class="px-4 py-8 text-center text-[12.5px] text-slate-500">
                    No server yet. The panel uses this machine until you add one.
                </p>
            </div>
        </PanelSection>

        <Modal
            :open="modalOpen"
            :title="editing ? `Edit ${editing.name}` : 'New server'"
            description="Each server runs its own worker: php artisan panel:host-run --server=ID"
            wide
            @close="modalOpen = false"
        >
            <form class="space-y-4" @submit.prevent="submit">
                <div class="grid gap-4 sm:grid-cols-2">
                    <FormField label="Name" :error="form.errors.name">
                        <input v-model="form.name" type="text" :class="inputClass" placeholder="Frankfurt 1" />
                    </FormField>
                    <FormField label="Hostname" :error="form.errors.hostname">
                        <input v-model="form.hostname" type="text" :class="inputClass" placeholder="srv1.example.com" />
                    </FormField>
                </div>

                <div class="grid gap-4 sm:grid-cols-3">
                    <FormField label="IP address" :error="form.errors.ip">
                        <input v-model="form.ip" type="text" :class="inputClass" placeholder="203.0.113.10" />
                    </FormField>
                    <FormField label="Account limit" :error="form.errors.max_accounts" hint="Empty means no limit">
                        <input v-model="form.max_accounts" type="number" min="1" :class="inputClass" placeholder="100" />
                    </FormField>
                    <FormField label="Note" :error="form.errors.notes">
                        <input v-model="form.notes" type="text" :class="inputClass" placeholder="Optional" />
                    </FormField>
                </div>

                <label class="flex items-center gap-2 text-[12.5px] text-slate-700">
                    <input v-model="form.is_default" type="checkbox" class="h-3.5 w-3.5 rounded border-slate-300" />
                    Use this server for new accounts by default
                </label>

                <div class="flex items-center justify-end gap-2 pt-1">
                    <button
                        type="button"
                        class="rounded border border-slate-300 px-3.5 py-2 text-[12.5px] font-medium text-slate-600 transition hover:bg-slate-50"
                        @click="modalOpen = false"
                    >
                        Cancel
                    </button>
                    <button
                        type="submit"
                        :disabled="form.processing"
                        class="inline-flex items-center gap-1.5 rounded border border-[#1d6f9d] bg-gradient-to-b from-[#3d9ccd] to-[#2a87ba] px-4 py-2 text-[12.5px] font-semibold text-white shadow-sm transition hover:from-[#46a6d7] hover:to-[#2f91c5] disabled:opacity-60"
                    >
                        <Icon :name="editing ? 'check' : 'plus'" :size="14" />
                        {{ editing ? 'Save server' : 'Add server' }}
                    </button>
                </div>
            </form>
        </Modal>
    </AppLayout>
</template>
