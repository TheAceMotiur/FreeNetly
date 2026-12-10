<script setup lang="ts">
import { useForm } from '@inertiajs/vue3';
import FormField from '@/components/ui/FormField.vue';
import PanelSection from '@/components/ui/PanelSection.vue';
import AppLayout from '@/layouts/AppLayout.vue';

const props = defineProps<{
    invoices: Array<{ id: number; number: string; customer: string | null; amount: string; status: string; dueAt: string | null; paidAt: string | null }>;
    clients: Array<{ id: number; email: string }>;
    canCreate: boolean;
}>();

const inputClass =
    'w-full rounded-lg border border-slate-300 bg-white px-3 py-2 text-[13px] text-slate-900 shadow-sm outline-none transition focus:border-[#2a87ba] focus:ring-2 focus:ring-[#2a87ba]/20';

const form = useForm({
    user_id: props.clients[0]?.id ? String(props.clients[0].id) : '',
    label: '',
    amount: '',
    due_days: '7',
});

function submit(): void {
    form.post('/billing', { preserveScroll: true, onSuccess: () => form.reset('label', 'amount') });
}

function payForm(id: number): void {
    if (window.confirm('Mark this invoice paid?')) {
        useForm({}).post(`/billing/${id}/pay`, { preserveScroll: true });
    }
}
</script>

<template>
    <AppLayout title="Billing" subtitle="Invoices for your account and your clients.">
        <PanelSection title="Invoices" :badge="`${invoices.length} shown`">
            <ul class="divide-y divide-[#eef1f4] text-[12.5px]">
                <li v-for="invoice in invoices" :key="invoice.id" class="flex flex-wrap items-center justify-between gap-2 py-2.5">
                    <div>
                        <p class="font-mono text-[12px] text-slate-800">{{ invoice.number }}</p>
                        <p class="text-[11px] text-slate-500">{{ invoice.customer }} · due {{ invoice.dueAt ?? '—' }}<span v-if="invoice.paidAt"> · paid {{ invoice.paidAt }}</span></p>
                    </div>
                    <div class="flex items-center gap-2">
                        <span class="font-semibold text-slate-800">{{ invoice.amount }}</span>
                        <span class="rounded px-2 py-0.5 text-[10.5px] font-semibold" :class="invoice.status === 'paid' ? 'bg-emerald-50 text-emerald-700' : invoice.status === 'overdue' ? 'bg-rose-50 text-rose-700' : 'bg-amber-50 text-amber-700'">{{ invoice.status }}</span>
                        <button v-if="invoice.status !== 'paid'" type="button" class="rounded border border-slate-300 bg-white px-2 py-1 text-[11px]" @click="payForm(invoice.id)">Mark paid</button>
                    </div>
                </li>
            </ul>
            <p v-if="invoices.length === 0" class="py-4 text-[12.5px] text-slate-500">No invoice yet.</p>
        </PanelSection>

        <PanelSection v-if="canCreate" title="New invoice">
            <form class="grid gap-3 sm:grid-cols-4" @submit.prevent="submit">
                <FormField label="Client" :error="form.errors.user_id">
                    <select v-model="form.user_id" :class="inputClass">
                        <option value="">Choose a client</option>
                        <option v-for="client in clients" :key="client.id" :value="String(client.id)">{{ client.email }}</option>
                    </select>
                </FormField>
                <FormField label="Description" :error="form.errors.label">
                    <input v-model="form.label" type="text" :class="inputClass" placeholder="Hosting, 1 month" />
                </FormField>
                <FormField label="Amount" :error="form.errors.amount">
                    <input v-model="form.amount" type="number" step="0.01" min="0.01" :class="inputClass" placeholder="9.99" />
                </FormField>
                <FormField label="Due in days" :error="form.errors.due_days">
                    <input v-model="form.due_days" type="number" min="1" max="90" :class="inputClass" />
                </FormField>
                <div class="sm:col-span-4">
                    <button type="submit" :disabled="form.processing" class="rounded border border-[#1d6f9d] bg-gradient-to-b from-[#3d9ccd] to-[#2a87ba] px-4 py-2 text-[12.5px] font-semibold text-white">Make invoice</button>
                </div>
            </form>
        </PanelSection>
    </AppLayout>
</template>
