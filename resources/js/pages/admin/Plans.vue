<script setup lang="ts">
import { router, useForm } from '@inertiajs/vue3';
import { ref } from 'vue';
import FormField from '@/components/ui/FormField.vue';
import Icon from '@/components/ui/Icon.vue';
import Modal from '@/components/ui/Modal.vue';
import PanelSection from '@/components/ui/PanelSection.vue';
import AppLayout from '@/layouts/AppLayout.vue';
import type { LimitForm, PlanRow } from '@/types/panel';

const props = defineProps<{
    plans: PlanRow[];
    defaults: Record<string, number>;
    summary: {
        plans: number;
        assigned: number;
        accounts: number;
    };
}>();

interface PlanForm {
    name: string;
    notes: string;
    is_reseller: boolean;
    max_accounts: string;
    price_cents: string;
    dns_template: string;
    limits: LimitForm;
}

const inputClass =
    'w-full rounded-lg border border-slate-300 bg-white px-3 py-2 text-[13px] text-slate-900 shadow-sm outline-none transition placeholder:text-slate-400 focus:border-[#2a87ba] focus:ring-2 focus:ring-[#2a87ba]/20';

const modalOpen = ref(false);
const editing = ref<PlanRow | null>(null);

function blank(): PlanForm {
    return {
        name: '',
        notes: '',
        is_reseller: false,
        max_accounts: '',
        price_cents: '0',
        dns_template: '',
        limits: {
            websites: '',
            databases: '',
            mailboxes: '',
            ftp_accounts: '',
            disk_mb: '',
            bandwidth_mb: '',
            inodes: '',
        },
    };
}

const form = useForm<PlanForm>(blank());

function openCreate(): void {
    editing.value = null;
    form.clearErrors();
    form.defaults(blank());
    form.reset();
    modalOpen.value = true;
}

function openEdit(plan: PlanRow): void {
    editing.value = plan;

    const value = (key: string): string => {
        const limit = plan.limits[key];
        return limit === null || limit === undefined ? '' : String(limit);
    };

    form.clearErrors();
    form.defaults({
        name: plan.name,
        notes: plan.notes ?? '',
        is_reseller: plan.isReseller === true,
        max_accounts: plan.maxAccounts === null || plan.maxAccounts === undefined ? '' : String(plan.maxAccounts),
        price_cents: String(plan.priceCents ?? 0),
        dns_template: plan.dnsTemplate ?? '',
        limits: {
            websites: value('websites'),
            databases: value('databases'),
            mailboxes: value('mailboxes'),
            ftp_accounts: value('ftp_accounts'),
            disk_mb: value('disk_mb'),
            bandwidth_mb: value('bandwidth_mb'),
            inodes: value('inodes'),
        },
    });
    form.reset();
    modalOpen.value = true;
}

function submit(): void {
    const options = { preserveScroll: true, onSuccess: () => (modalOpen.value = false) };

    if (editing.value) {
        form.put(`/admin/plans/${editing.value.id}`, options);
    } else {
        form.post('/admin/plans', options);
    }
}

function remove(plan: PlanRow): void {
    if (!window.confirm(`Delete the plan ${plan.name}?`)) {
        return;
    }

    router.delete(`/admin/plans/${plan.id}`, { preserveScroll: true });
}

function caps(plan: PlanRow): string {
    const value = (key: string): string => {
        const limit = plan.limits[key];
        return limit === null || limit === undefined ? 'default' : String(limit);
    };

    return [
        plan.isReseller ? `reseller plan, ${plan.maxAccounts ?? 'default'} clients` : 'account plan',
        `${((plan.priceCents ?? 0) / 100).toFixed(2)} per month`,
        plan.dnsTemplate ? 'DNS template' : 'no DNS template',
        `${value('websites')} sites`,
        `${value('databases')} DB`,
        `${value('mailboxes')} mail`,
        `${value('ftp_accounts')} FTP`,
        `${value('disk_mb')} MB disk`,
        `${value('bandwidth_mb')} MB traffic`,
        `${value('inodes')} inodes`,
    ].join(' · ');
}
</script>

<template>
    <AppLayout
        title="Plans"
        subtitle="Named sets of limits. Assign a plan to an account, then change one account on its own if you need to."
    >
        <template #actions>
            <button
                type="button"
                class="inline-flex items-center gap-1.5 rounded border border-[#1d6f9d] bg-gradient-to-b from-[#3d9ccd] to-[#2a87ba] px-3 py-1.5 text-[12px] font-semibold text-white shadow-sm transition hover:from-[#46a6d7] hover:to-[#2f91c5]"
                @click="openCreate"
            >
                <Icon name="plus" :size="14" />
                New plan
            </button>
        </template>

        <div class="mb-4 grid gap-3 sm:grid-cols-3">
            <div class="rounded-md border border-[#c9d4de] bg-white px-4 py-3 shadow-[0_1px_2px_rgba(15,40,60,0.06)]">
                <p class="text-[11px] tracking-wide text-slate-500 uppercase">Plans</p>
                <p class="mt-1 text-[20px] font-semibold text-[#1d3d52]">{{ summary.plans }}</p>
            </div>
            <div class="rounded-md border border-[#c9d4de] bg-white px-4 py-3 shadow-[0_1px_2px_rgba(15,40,60,0.06)]">
                <p class="text-[11px] tracking-wide text-slate-500 uppercase">Accounts on a plan</p>
                <p class="mt-1 text-[20px] font-semibold text-[#1d3d52]">
                    {{ summary.assigned }} / {{ summary.accounts }}
                </p>
            </div>
            <div class="rounded-md border border-[#c9d4de] bg-white px-4 py-3 shadow-[0_1px_2px_rgba(15,40,60,0.06)]">
                <p class="text-[11px] tracking-wide text-slate-500 uppercase">Server default disk</p>
                <p class="mt-1 text-[20px] font-semibold text-[#1d3d52]">{{ defaults.disk_mb }} MB</p>
            </div>
        </div>

        <PanelSection title="All plans" :badge="`${plans.length} total`">
            <div class="-mx-4 -my-4 overflow-x-auto">
                <table class="w-full text-left text-[12.5px]">
                    <thead class="border-b border-[#e0e6ec] bg-[#f7f9fb] text-[11px] tracking-wide text-slate-500 uppercase">
                        <tr>
                            <th class="px-4 py-2 font-semibold">Plan</th>
                            <th class="px-3 py-2 font-semibold">Limits</th>
                            <th class="px-3 py-2 font-semibold">Accounts</th>
                            <th class="px-4 py-2 text-right font-semibold">Actions</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-[#eef1f4]">
                        <tr v-for="plan in plans" :key="plan.id" class="hover:bg-[#f5f9fc]">
                            <td class="px-4 py-2.5">
                                <p class="font-medium text-slate-800">{{ plan.name }}</p>
                                <p class="text-[11px] text-slate-500">{{ plan.notes ?? 'No note' }}</p>
                            </td>
                            <td class="px-3 py-2.5 font-mono text-[11.5px] text-slate-600">{{ caps(plan) }}</td>
                            <td class="px-3 py-2.5 text-slate-700">{{ plan.users }}</td>
                            <td class="px-4 py-2.5">
                                <div class="flex items-center justify-end gap-1">
                                    <button
                                        type="button"
                                        class="rounded p-1.5 text-slate-400 transition hover:bg-slate-100 hover:text-slate-700"
                                        title="Edit plan"
                                        @click="openEdit(plan)"
                                    >
                                        <Icon name="pencil" :size="15" />
                                    </button>
                                    <button
                                        type="button"
                                        class="rounded p-1.5 text-slate-400 transition hover:bg-rose-50 hover:text-rose-600"
                                        title="Delete plan"
                                        @click="remove(plan)"
                                    >
                                        <Icon name="trash" :size="15" />
                                    </button>
                                </div>
                            </td>
                        </tr>
                    </tbody>
                </table>

                <p v-if="plans.length === 0" class="px-4 py-8 text-center text-[12.5px] text-slate-500">
                    No plan yet. Create one and assign it on the Accounts page.
                </p>
            </div>
        </PanelSection>

        <Modal
            :open="modalOpen"
            :title="editing ? `Edit ${editing.name}` : 'New plan'"
            description="A field left empty uses the server default. Zero blocks new items."
            wide
            @close="modalOpen = false"
        >
            <form class="space-y-4" @submit.prevent="submit">
                <div class="grid gap-4 sm:grid-cols-2">
                    <FormField label="Name" :error="form.errors.name">
                        <input v-model="form.name" type="text" :class="inputClass" />
                    </FormField>
                    <FormField label="Note" :error="form.errors.notes">
                        <input v-model="form.notes" type="text" :class="inputClass" placeholder="Optional" />
                    </FormField>
                </div>

                <div class="flex flex-wrap items-end gap-4 rounded border border-slate-200 bg-[#fbfcfd] p-3">
                    <label class="flex items-center gap-2 text-[12.5px] text-slate-700">
                        <input v-model="form.is_reseller" type="checkbox" class="h-3.5 w-3.5 rounded border-slate-300" />
                        Reseller plan (sold to resellers)
                    </label>
                    <FormField label="Client accounts" :error="form.errors.max_accounts" hint="Empty uses the server default">
                        <input v-model="form.max_accounts" type="number" min="0" :class="inputClass" placeholder="25" />
                    </FormField>
                    <FormField label="Price in cents per month" :error="form.errors.price_cents" hint="Used to prorate a plan change">
                        <input v-model="form.price_cents" type="number" min="0" :class="inputClass" placeholder="1500" />
                    </FormField>
                </div>

                <FormField
                    label="DNS template"
                    :error="form.errors.dns_template"
                    hint="One record per line: name type value [priority]. Use {{domain}} and {{ip}}."
                >
                    <textarea
                        v-model="form.dns_template"
                        rows="4"
                        :class="inputClass"
                        placeholder="@ A {{ip}}\nwww CNAME {{domain}}\n@ MX mail.{{domain}} 10"
                    />
                </FormField>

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
                    <FormField label="Traffic (MB/month)" :error="form.errors['limits.bandwidth_mb']">
                        <input v-model="form.limits.bandwidth_mb" type="number" min="0" :class="inputClass" :placeholder="String(defaults.bandwidth_mb)" />
                    </FormField>
                    <FormField label="Files (inodes)" :error="form.errors['limits.inodes']">
                        <input v-model="form.limits.inodes" type="number" min="0" :class="inputClass" :placeholder="String(defaults.inodes)" />
                    </FormField>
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
                        {{ editing ? 'Save plan' : 'Create plan' }}
                    </button>
                </div>
            </form>
        </Modal>
    </AppLayout>
</template>
