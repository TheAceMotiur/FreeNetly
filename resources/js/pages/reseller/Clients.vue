<script setup lang="ts">
import { Link, router, useForm } from '@inertiajs/vue3';
import { computed, ref } from 'vue';
import FormField from '@/components/ui/FormField.vue';
import Icon from '@/components/ui/Icon.vue';
import Modal from '@/components/ui/Modal.vue';
import PanelSection from '@/components/ui/PanelSection.vue';
import StatusBadge from '@/components/ui/StatusBadge.vue';
import UsageMeter from '@/components/ui/UsageMeter.vue';
import AppLayout from '@/layouts/AppLayout.vue';
import type { ClientQuota, ClientRow, LimitForm, PlanChoice, PoolRow } from '@/types/panel';

const props = defineProps<{
    clients: ClientRow[];
    quota: ClientQuota;
    pool: Record<string, PoolRow>;
    plans: PlanChoice[];
    defaults: {
        websites: number;
        databases: number;
        mailboxes: number;
        ftp_accounts: number;
        disk_mb: number;
    };
    summary: {
        clients: number;
        suspended: number;
        websites: number;
    };
}>();

interface ClientForm {
    name: string;
    email: string;
    username: string;
    password: string;
    plan_id: string;
    suspended: boolean;
    limits: LimitForm;
}

const inputClass =
    'w-full rounded-lg border border-slate-300 bg-white px-3 py-2 text-[13px] text-slate-900 shadow-sm outline-none transition placeholder:text-slate-400 focus:border-[#2a87ba] focus:ring-2 focus:ring-[#2a87ba]/20';

const modalOpen = ref(false);
const editing = ref<ClientRow | null>(null);

function blank(): ClientForm {
    return {
        name: '',
        email: '',
        username: '',
        password: '',
        plan_id: '',
        suspended: false,
        limits: {
            websites: '',
            databases: '',
            mailboxes: '',
            ftp_accounts: '',
            disk_mb: '',
        },
    };
}

const form = useForm<ClientForm>(blank());

const quotaPercent = computed(() =>
    props.quota.quota > 0 ? Math.min(100, (props.quota.used / props.quota.quota) * 100) : 100,
);

const full = computed(() => props.quota.used >= props.quota.quota);

const poolRows = computed(() =>
    (['disk_mb', 'bandwidth_mb'] as const)
        .map((key) => {
            const row = props.pool[key];

            if (!row) {
                return null;
            }

            return {
                label: key === 'disk_mb' ? 'Disk sold and used' : 'Traffic used',
                value: `${row.used} / ${row.limit} MB · ${row.sold} MB sold`,
                percent: row.percent,
            };
        })
        .filter((row) => row !== null),
);

function openCreate(): void {
    editing.value = null;
    form.clearErrors();
    form.defaults(blank());
    form.reset();
    modalOpen.value = true;
}

function openEdit(client: ClientRow): void {
    editing.value = client;
    form.clearErrors();
    form.defaults({
        name: client.name,
        email: client.email,
        username: client.username ?? '',
        password: '',
        plan_id: client.planId ? String(client.planId) : '',
        suspended: client.suspended,
        limits: {
            websites: String(client.limits.websites),
            databases: String(client.limits.databases),
            mailboxes: String(client.limits.mailboxes),
            ftp_accounts: String(client.limits.ftp_accounts),
            disk_mb: String(client.limits.disk_mb),
        },
    });
    form.reset();
    modalOpen.value = true;
}

function applyPlan(): void {
    const plan = props.plans.find((item) => String(item.id) === form.plan_id);

    if (!plan) {
        return;
    }

    form.limits = {
        websites: plan.limits.websites === null ? '' : String(plan.limits.websites),
        databases: plan.limits.databases === null ? '' : String(plan.limits.databases),
        mailboxes: plan.limits.mailboxes === null ? '' : String(plan.limits.mailboxes),
        ftp_accounts: plan.limits.ftp_accounts === null ? '' : String(plan.limits.ftp_accounts),
        disk_mb: plan.limits.disk_mb === null ? '' : String(plan.limits.disk_mb),
    };
}

function submit(): void {
    const options = { preserveScroll: true, onSuccess: () => (modalOpen.value = false) };

    if (editing.value) {
        form.put(`/reseller/clients/${editing.value.id}`, options);
    } else {
        form.post('/reseller/clients', options);
    }
}

function toggleStatus(client: ClientRow): void {
    const verb = client.suspended ? 'Reactivate' : 'Suspend';

    if (!window.confirm(`${verb} ${client.email}?`)) {
        return;
    }

    router.post(`/reseller/clients/${client.id}/status`, {}, { preserveScroll: true });
}

function resetPassword(client: ClientRow): void {
    if (!window.confirm(`Give ${client.username ?? client.email} a new temporary password?`)) {
        return;
    }

    router.post(`/reseller/clients/${client.id}/password`, {}, { preserveScroll: true });
}

function remove(client: ClientRow): void {
    if (!window.confirm(`Delete ${client.email}? An account that still owns sites cannot be deleted.`)) {
        return;
    }

    router.delete(`/reseller/clients/${client.id}`, { preserveScroll: true });
}

function owns(client: ClientRow): string {
    return [
        `${client.counts.websites} sites`,
        `${client.counts.databases} DB`,
        `${client.counts.mailboxes} mail`,
        `${client.counts.ftp_accounts} FTP`,
    ].join(' · ');
}

function caps(client: ClientRow): string {
    return [
        `${client.limits.websites} sites`,
        `${client.limits.databases} DB`,
        `${client.limits.mailboxes} mail`,
        `${client.limits.ftp_accounts} FTP`,
        `${client.limits.disk_mb} MB`,
    ].join(' · ');
}
</script>

<template>
    <AppLayout
        title="Clients"
        subtitle="Create and manage the accounts under your reseller account. You cannot give a client more than you have."
    >
        <template #actions>
            <button
                type="button"
                class="inline-flex items-center gap-1.5 rounded border border-[#1d6f9d] bg-gradient-to-b from-[#3d9ccd] to-[#2a87ba] px-3 py-1.5 text-[12px] font-semibold text-white shadow-sm transition hover:from-[#46a6d7] hover:to-[#2f91c5] disabled:opacity-60"
                :disabled="full"
                @click="openCreate"
            >
                <Icon name="plus" :size="14" />
                New client
            </button>
        </template>

        <div class="mb-4 grid gap-3 sm:grid-cols-4">
            <div class="rounded-md border border-[#c9d4de] bg-white px-4 py-3 shadow-[0_1px_2px_rgba(15,40,60,0.06)]">
                <p class="text-[11px] tracking-wide text-slate-500 uppercase">Clients</p>
                <p class="mt-1 text-[20px] font-semibold text-[#1d3d52]">{{ summary.clients }}</p>
            </div>
            <div class="rounded-md border border-[#c9d4de] bg-white px-4 py-3 shadow-[0_1px_2px_rgba(15,40,60,0.06)]">
                <p class="text-[11px] tracking-wide text-slate-500 uppercase">Active</p>
                <p class="mt-1 text-[20px] font-semibold text-[#1d3d52]">
                    {{ summary.clients - summary.suspended }}
                </p>
            </div>
            <div class="rounded-md border border-[#c9d4de] bg-white px-4 py-3 shadow-[0_1px_2px_rgba(15,40,60,0.06)]">
                <p class="text-[11px] tracking-wide text-slate-500 uppercase">Suspended</p>
                <p class="mt-1 text-[20px] font-semibold text-[#1d3d52]">{{ summary.suspended }}</p>
            </div>
            <div class="rounded-md border border-[#c9d4de] bg-white px-4 py-3 shadow-[0_1px_2px_rgba(15,40,60,0.06)]">
                <p class="text-[11px] tracking-wide text-slate-500 uppercase">Client quota</p>
                <p class="mt-1 text-[20px] font-semibold text-[#1d3d52]">
                    {{ quota.used }} / {{ quota.quota }}
                </p>
                <div class="mt-1.5 h-1.5 w-full overflow-hidden rounded-full bg-[#e9edf1]">
                    <div
                        class="h-full rounded-full"
                        :class="full ? 'bg-[#d9534f]' : 'bg-[#63b565]'"
                        :style="{ width: `${quotaPercent}%` }"
                    />
                </div>
            </div>
        </div>

        <div
            v-if="full"
            class="mb-4 flex items-start gap-2 rounded border border-amber-200 bg-amber-50 px-3 py-2 text-[12.5px] text-amber-800"
        >
            <Icon name="alert" :size="15" class="mt-0.5" />
            <p>
                You have used all {{ quota.quota }} client slots. Remove a client or ask the
                administrator for a larger reseller quota.
            </p>
        </div>

        <div v-if="poolRows.length > 0" class="mb-4">
            <PanelSection title="What you may sell" :badge="'your own disk and traffic'">
                <div class="space-y-3.5">
                    <UsageMeter
                        v-for="row in poolRows"
                        :key="row.label"
                        :label="row.label"
                        :value="row.value"
                        :percent="row.percent"
                    />
                </div>
                <p class="mt-3 text-[11px] text-slate-500">
                    These bars count your clients too. A client plan that would pass the total is refused.
                </p>
            </PanelSection>
        </div>

        <PanelSection title="Your clients" :badge="`${clients.length} total`">
            <div class="-mx-4 -my-4 overflow-x-auto">
                <table class="w-full text-left text-[12.5px]">
                    <thead class="border-b border-[#e0e6ec] bg-[#f7f9fb] text-[11px] tracking-wide text-slate-500 uppercase">
                        <tr>
                            <th class="px-4 py-2 font-semibold">Client</th>
                            <th class="px-3 py-2 font-semibold">Plan</th>
                            <th class="hidden px-3 py-2 font-semibold lg:table-cell">Owns</th>
                            <th class="hidden px-3 py-2 font-semibold md:table-cell">Limits</th>
                            <th class="px-3 py-2 font-semibold">Access</th>
                            <th class="px-4 py-2 text-right font-semibold">Actions</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-[#eef1f4]">
                        <tr v-for="client in clients" :key="client.id" class="hover:bg-[#f5f9fc]">
                            <td class="px-4 py-2.5">
                                <p class="font-medium text-slate-800">
                                    <Link :href="`/reseller/clients/${client.id}`" class="hover:text-[#1b7fb8] hover:underline">
                                        {{ client.username }}
                                    </Link>
                                    <span class="text-[11px] font-normal text-slate-400">{{ client.name }}</span>
                                </p>
                                <p class="font-mono text-[11px] text-slate-500">{{ client.email }}</p>
                            </td>
                            <td class="px-3 py-2.5 text-slate-700">{{ client.planName ?? 'Server default' }}</td>
                            <td class="hidden px-3 py-2.5 text-slate-600 lg:table-cell">{{ owns(client) }}</td>
                            <td class="hidden px-3 py-2.5 text-slate-600 md:table-cell">{{ caps(client) }}</td>
                            <td class="px-3 py-2.5">
                                <StatusBadge
                                    :status="client.suspended ? 'suspended' : 'active'"
                                    :label="client.suspended ? 'Suspended' : 'Active'"
                                />
                            </td>
                            <td class="px-4 py-2.5">
                                <div class="flex items-center justify-end gap-1">
                                    <button
                                        type="button"
                                        class="rounded p-1.5 text-slate-400 transition hover:bg-slate-100 hover:text-slate-700"
                                        title="Edit client, plan and limits"
                                        @click="openEdit(client)"
                                    >
                                        <Icon name="pencil" :size="15" />
                                    </button>
                                    <button
                                        type="button"
                                        class="rounded p-1.5 text-slate-400 transition hover:bg-slate-100 hover:text-slate-700"
                                        title="New temporary password"
                                        @click="resetPassword(client)"
                                    >
                                        <Icon name="key" :size="15" />
                                    </button>
                                    <button
                                        type="button"
                                        class="rounded p-1.5 transition"
                                        :class="
                                            client.suspended
                                                ? 'text-emerald-500 hover:bg-emerald-50 hover:text-emerald-700'
                                                : 'text-amber-500 hover:bg-amber-50 hover:text-amber-700'
                                        "
                                        :title="client.suspended ? 'Reactivate access' : 'Suspend access'"
                                        @click="toggleStatus(client)"
                                    >
                                        <Icon :name="client.suspended ? 'check' : 'lock'" :size="15" />
                                    </button>
                                    <button
                                        type="button"
                                        class="rounded p-1.5 text-slate-400 transition hover:bg-rose-50 hover:text-rose-600"
                                        title="Delete client"
                                        @click="remove(client)"
                                    >
                                        <Icon name="trash" :size="15" />
                                    </button>
                                </div>
                            </td>
                        </tr>
                    </tbody>
                </table>

                <p v-if="clients.length === 0" class="px-4 py-8 text-center text-[12.5px] text-slate-500">
                    No clients yet. Create the first account under your reseller account.
                </p>
            </div>
        </PanelSection>

        <Modal
            :open="modalOpen"
            :title="editing ? `Edit ${editing.username}` : 'New client'"
            description="The client signs in with the e-mail address or the username."
            wide
            @close="modalOpen = false"
        >
            <form class="space-y-4" @submit.prevent="submit">
                <div class="grid gap-4 sm:grid-cols-2">
                    <FormField label="Name" :error="form.errors.name">
                        <input v-model="form.name" type="text" :class="inputClass" autocomplete="off" />
                    </FormField>
                    <FormField label="E-mail" :error="form.errors.email">
                        <input v-model="form.email" type="email" :class="inputClass" autocomplete="off" />
                    </FormField>
                </div>

                <div class="grid gap-4 sm:grid-cols-2">
                    <FormField
                        v-if="!editing"
                        label="Username"
                        :error="form.errors.username"
                        hint="Optional, from the e-mail"
                    >
                        <input v-model="form.username" type="text" :class="inputClass" autocomplete="off" />
                    </FormField>
                    <FormField
                        :label="editing ? 'New password' : 'Password'"
                        :error="form.errors.password"
                        :hint="editing ? 'Leave empty to keep' : '8 characters or more'"
                    >
                        <input v-model="form.password" type="password" :class="inputClass" autocomplete="new-password" />
                    </FormField>
                </div>

                <FormField label="Plan" :error="form.errors.plan_id" hint="Fills the limits below">
                    <select v-model="form.plan_id" :class="inputClass" @change="applyPlan">
                        <option value="">Server default</option>
                        <option
                            v-for="plan in plans"
                            :key="plan.id"
                            :value="String(plan.id)"
                            :disabled="!plan.assignable"
                        >
                            {{ plan.name }}{{ plan.assignable ? '' : ' (bigger than your own limits)' }}
                        </option>
                    </select>
                </FormField>

                <label class="flex items-center gap-2 text-[12.5px] text-slate-700">
                    <input
                        v-model="form.suspended"
                        type="checkbox"
                        class="h-3.5 w-3.5 rounded border-slate-300 text-[#2a87ba] focus:ring-[#2a87ba]"
                    />
                    Suspend this client
                </label>

                <div class="rounded-md border border-[#d8e0e7] bg-[#fbfcfd] p-3.5">
                    <p class="text-[12px] font-semibold text-slate-700">Limits</p>
                    <p class="mt-0.5 mb-3 text-[11px] text-slate-500">
                        Empty uses the plan, then the server default. A client may not get more than
                        you have.
                    </p>
                    <div class="grid gap-3 sm:grid-cols-3">
                        <FormField label="Websites" :error="form.errors['limits.websites']">
                            <input v-model="form.limits.websites" type="number" min="0" :class="inputClass" :placeholder="String(defaults.websites)" />
                        </FormField>
                        <FormField label="Databases" :error="form.errors['limits.databases']">
                            <input v-model="form.limits.databases" type="number" min="0" :class="inputClass" :placeholder="String(defaults.databases)" />
                        </FormField>
                        <FormField label="Mailboxes" :error="form.errors['limits.mailboxes']">
                            <input v-model="form.limits.mailboxes" type="number" min="0" :class="inputClass" :placeholder="String(defaults.mailboxes)" />
                        </FormField>
                        <FormField label="FTP accounts" :error="form.errors['limits.ftp_accounts']">
                            <input v-model="form.limits.ftp_accounts" type="number" min="0" :class="inputClass" :placeholder="String(defaults.ftp_accounts)" />
                        </FormField>
                        <FormField label="Disk (MB)" :error="form.errors['limits.disk_mb']">
                            <input v-model="form.limits.disk_mb" type="number" min="0" :class="inputClass" :placeholder="String(defaults.disk_mb)" />
                        </FormField>
                    </div>
                </div>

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
                        {{ editing ? 'Save client' : 'Create client' }}
                    </button>
                </div>
            </form>
        </Modal>
    </AppLayout>
</template>
