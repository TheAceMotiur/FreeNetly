<script setup lang="ts">
import { router, useForm, usePage } from '@inertiajs/vue3';
import { computed, ref } from 'vue';
import FormField from '@/components/ui/FormField.vue';
import Icon from '@/components/ui/Icon.vue';
import PanelSection from '@/components/ui/PanelSection.vue';
import StatusBadge from '@/components/ui/StatusBadge.vue';
import UsageMeter from '@/components/ui/UsageMeter.vue';
import AppLayout from '@/layouts/AppLayout.vue';
import type { ClientRow, LimitSummary, PlanChoice } from '@/types/panel';

const props = defineProps<{
    client: ClientRow;
    limits: Record<string, LimitSummary>;
    sites: Array<{ id: number; domain: string; status: string }>;
    plans: PlanChoice[];
    quota: { used: number; quota: number };
    parent: string | null;
    resellers: Array<{ id: number; label: string }>;
}>();

const inputClass =
    'w-full rounded-lg border border-slate-300 bg-white px-3 py-2 text-[13px] text-slate-900 shadow-sm outline-none transition focus:border-[#2a87ba] focus:ring-2 focus:ring-[#2a87ba]/20';

const planId = ref<string>(props.client.planId ? String(props.client.planId) : '');
const changing = ref(false);

const meters = computed(() =>
    (['websites', 'databases', 'mailboxes', 'ftp_accounts', 'disk_mb'] as const).map((key) => {
        const row = props.limits[key] ?? { used: 0, limit: 0 };
        const unit = key === 'disk_mb' ? 'MB' : '';

        return {
            label: key.replace('_', ' '),
            value: `${row.used} / ${row.limit} ${unit}`.trim(),
            percent: row.percent ?? (row.limit > 0 ? (row.used / row.limit) * 100 : 0),
        };
    }),
);

const open = computed(() => props.sites.filter((site) => site.status === 'active').length);

const form = useForm({ plan_id: planId.value });

const page = usePage<{ flash?: { dryRun?: string[] } }>();
const movePlan = computed(() => page.props.flash?.dryRun ?? []);
const targetReseller = ref<string>('');
const movePlanId = ref<string>('');
const moveForm = useForm({ to_user_id: '', plan_id: '' });

function moveData(): Record<string, string> {
    return { to_user_id: targetReseller.value, plan_id: movePlanId.value };
}

function checkMove(): void {
    moveForm.transform(() => moveData()).post(`/reseller/clients/${props.client.id}/move/preview`, {
        preserveScroll: true,
    });
}

function startMove(): void {
    if (!window.confirm(`Move ${props.client.email} to ${targetReseller.value === '' ? 'the panel' : 'the chosen reseller'}?`)) {
        return;
    }

    moveForm.transform(() => moveData()).post(`/reseller/clients/${props.client.id}/move`, {
        preserveScroll: true,
    });
}

function changePlan(): void {
    changing.value = true;

    form.transform((data) => ({ plan_id: data.plan_id })).post(`/reseller/clients/${props.client.id}/plan`, {
        preserveScroll: true,
        onFinish: () => (changing.value = false),
    });
}

function toggleStatus(): void {
    const verb = props.client.suspended ? 'Reactivate' : 'Suspend';

    if (window.confirm(`${verb} ${props.client.email}?`)) {
        router.post(`/reseller/clients/${props.client.id}/status`, {}, { preserveScroll: true });
    }
}

function resetPassword(): void {
    if (window.confirm(`Give ${props.client.username ?? props.client.email} a new temporary password?`)) {
        router.post(`/reseller/clients/${props.client.id}/password`, {}, { preserveScroll: true });
    }
}

function signInAsClient(): void {
    if (window.confirm(`Sign in as ${props.client.email}? You can return to your own account from the banner.`)) {
        router.post(`/reseller/clients/${props.client.id}/login`, {}, { preserveScroll: true });
    }
}
</script>

<template>
    <AppLayout :title="`Client ${client.username ?? client.email}`" :subtitle="client.name">
        <template #actions>
            <a
                href="/reseller/clients"
                class="rounded border border-slate-300 bg-white px-3 py-1.5 text-[12px] font-medium text-slate-700"
            >
                All clients
            </a>
        </template>

        <div class="mb-4 grid gap-3 sm:grid-cols-4">
            <div class="rounded-md border border-[#c9d4de] bg-white px-4 py-3">
                <p class="text-[11px] tracking-wide text-slate-500 uppercase">Plan</p>
                <p class="mt-1 text-[15px] font-semibold text-[#1d3d52]">{{ client.planName ?? 'Server default' }}</p>
            </div>
            <div class="rounded-md border border-[#c9d4de] bg-white px-4 py-3">
                <p class="text-[11px] tracking-wide text-slate-500 uppercase">Sites</p>
                <p class="mt-1 text-[20px] font-semibold text-[#1d3d52]">{{ client.counts.websites }}</p>
                <p class="text-[10.5px] text-slate-400">{{ open }} active</p>
            </div>
            <div class="rounded-md border border-[#c9d4de] bg-white px-4 py-3">
                <p class="text-[11px] tracking-wide text-slate-500 uppercase">Access</p>
                <p class="mt-1">
                    <StatusBadge
                        :status="client.suspended ? 'suspended' : 'active'"
                        :label="client.suspended ? 'Suspended' : 'Active'"
                    />
                </p>
            </div>
            <div class="rounded-md border border-[#c9d4de] bg-white px-4 py-3">
                <p class="text-[11px] tracking-wide text-slate-500 uppercase">Client slots</p>
                <p class="mt-1 text-[20px] font-semibold text-[#1d3d52]">{{ quota.used }} / {{ quota.quota }}</p>
            </div>
        </div>

        <div class="grid items-start gap-4 lg:grid-cols-2">
            <PanelSection title="Use against the limits">
                <div class="space-y-3.5">
                    <UsageMeter
                        v-for="item in meters"
                        :key="item.label"
                        :label="item.label"
                        :value="item.value"
                        :percent="item.percent"
                    />
                </div>
                <p class="mt-3 text-[11px] text-slate-500">
                    A client may not get more than you have. An amber bar means 80% or more is used.
                </p>
            </PanelSection>

            <PanelSection title="Plan and access">
                <form class="space-y-3" @submit.prevent="changePlan">
                    <FormField label="Plan" :error="form.errors.plan_id">
                        <select v-model="planId" :class="inputClass" @change="form.plan_id = planId">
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
                    <button
                        type="submit"
                        :disabled="changing"
                        class="rounded border border-[#1d6f9d] bg-gradient-to-b from-[#3d9ccd] to-[#2a87ba] px-3 py-1.5 text-[12px] font-semibold text-white disabled:opacity-60"
                    >
                        Change plan
                    </button>
                </form>

                <div class="mt-4 flex flex-wrap gap-2">
                    <button
                        type="button"
                        class="rounded border border-slate-300 bg-white px-3 py-1.5 text-[12px] font-medium text-slate-700"
                        @click="toggleStatus"
                    >
                        {{ client.suspended ? 'Reactivate' : 'Suspend' }}
                    </button>
                    <button
                        type="button"
                        class="inline-flex items-center gap-1.5 rounded border border-slate-300 bg-white px-3 py-1.5 text-[12px] font-medium text-slate-700"
                        @click="resetPassword"
                    >
                        <Icon name="key" :size="13" />
                        New password
                    </button>
                    <button
                        v-if="!client.suspended"
                        type="button"
                        class="inline-flex items-center gap-1.5 rounded border border-slate-300 bg-white px-3 py-1.5 text-[12px] font-medium text-slate-700"
                        @click="signInAsClient"
                    >
                        <Icon name="arrow" :size="13" />
                        Sign in as client
                    </button>
                </div>

                <p class="mt-3 font-mono text-[11.5px] text-slate-500">{{ client.email }}</p>
                <p class="text-[11px] text-slate-400">Client since {{ client.createdAt ?? 'an unknown date' }}</p>
            </PanelSection>

            <PanelSection title="Move this client" :badge="parent ?? 'in the panel'">
                <p class="mb-2 text-[12px] text-slate-600">
                    The client stays with <span class="font-mono">{{ parent ?? 'the panel' }}</span> until
                    the move is finished here. A check writes nothing.
                </p>
                <div class="grid gap-2 sm:grid-cols-2">
                    <FormField label="New reseller" hint="Empty moves the client back to the panel">
                        <select v-model="targetReseller" :class="inputClass">
                            <option value="">Back to the panel</option>
                            <option v-for="reseller in resellers" :key="reseller.id" :value="String(reseller.id)">
                                {{ reseller.label }}
                            </option>
                        </select>
                    </FormField>
                    <FormField label="New plan" hint="Empty keeps the server default">
                        <select v-model="movePlanId" :class="inputClass">
                            <option value="">Server default</option>
                            <option v-for="plan in plans" :key="plan.id" :value="String(plan.id)">
                                {{ plan.name }}
                            </option>
                        </select>
                    </FormField>
                </div>
                <div class="mt-2 flex flex-wrap gap-2">
                    <button type="button" class="rounded border border-slate-300 bg-white px-3 py-1.5 text-[12px] font-medium text-slate-700" @click="checkMove">
                        Check the move
                    </button>
                    <button type="button" class="rounded border border-[#1d6f9d] bg-gradient-to-b from-[#3d9ccd] to-[#2a87ba] px-3 py-1.5 text-[12px] font-semibold text-white" @click="startMove">
                        Move the client
                    </button>
                </div>
                <div v-if="movePlan.length > 0" class="mt-3 rounded border border-sky-200 bg-sky-50 px-3 py-2">
                    <p class="text-[11.5px] font-semibold text-sky-900">Nothing was moved:</p>
                    <ul class="mt-1 space-y-0.5 text-[11px] text-sky-800">
                        <li v-for="(line, index) in movePlan" :key="index">{{ line }}</li>
                    </ul>
                </div>
            </PanelSection>

            <PanelSection title="Sites" :badge="`${sites.length}`" class="lg:col-span-2">
                <div v-if="sites.length" class="-mx-4 -my-4 overflow-x-auto">
                    <table class="w-full text-left text-[12.5px]">
                        <thead class="border-b border-[#e0e6ec] bg-[#f7f9fb] text-[11px] tracking-wide text-slate-500 uppercase">
                            <tr>
                                <th class="px-4 py-2 font-semibold">Domain</th>
                                <th class="px-3 py-2 font-semibold">Status</th>
                                <th class="px-4 py-2 text-right font-semibold">Open</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-[#eef1f4]">
                            <tr v-for="site in sites" :key="site.id" class="hover:bg-[#f5f9fc]">
                                <td class="px-4 py-2.5 font-medium text-slate-800">{{ site.domain }}</td>
                                <td class="px-3 py-2.5 text-slate-600">{{ site.status }}</td>
                                <td class="px-4 py-2.5 text-right">
                                    <a :href="`/websites/${site.id}`" class="text-[11.5px] font-medium text-[#1b7fb8] hover:underline">
                                        Open
                                    </a>
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>
                <p v-else class="text-[12px] text-slate-500">This client has no site.</p>
            </PanelSection>
        </div>
    </AppLayout>
</template>
