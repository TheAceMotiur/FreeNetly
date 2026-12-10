<script setup lang="ts">
import { useForm } from '@inertiajs/vue3';
import FormField from '@/components/ui/FormField.vue';
import Icon from '@/components/ui/Icon.vue';
import PanelSection from '@/components/ui/PanelSection.vue';
import AppLayout from '@/layouts/AppLayout.vue';

const props = defineProps<{
    plans: Array<{ id: number; name: string; limits: Record<string, number | null>; users: number }>;
    defaults: Record<string, number>;
}>();

const keys = ['websites', 'databases', 'mailboxes', 'ftp_accounts', 'disk_mb', 'bandwidth_mb', 'inodes'] as const;

const labels: Record<string, string> = {
    websites: 'Websites',
    databases: 'Databases',
    mailboxes: 'Mailboxes',
    ftp_accounts: 'FTP',
    disk_mb: 'Disk (MB)',
    bandwidth_mb: 'Traffic (MB)',
    inodes: 'Files',
};

const form = useForm({
    name: '',
    notes: '',
    limits: Object.fromEntries(keys.map((key) => [key, ''])) as Record<string, string>,
});

const inputClass =
    'w-full rounded-lg border border-slate-300 bg-white px-3 py-2 text-[13px] text-slate-900 shadow-sm outline-none transition focus:border-[#2a87ba] focus:ring-2 focus:ring-[#2a87ba]/20';

function submit(): void {
    form.post('/reseller/plans', { preserveScroll: true, onSuccess: () => form.reset() });
}
</script>

<template>
    <AppLayout title="Your plans" subtitle="Plans you sell to your clients. A plan can never give more than you have.">
        <PanelSection title="Plans" :badge="`${plans.length} total`">
            <ul class="divide-y divide-[#eef1f4] text-[12.5px]">
                <li v-for="plan in plans" :key="plan.id" class="py-2.5">
                    <p class="font-medium text-slate-800">{{ plan.name }} <span class="text-[11px] font-normal text-slate-500">· {{ plan.users }} client(s)</span></p>
                    <p class="font-mono text-[11px] text-slate-500">
                        {{ keys.map((key) => `${labels[key]}: ${plan.limits[key] ?? 'default'}`).join(' · ') }}
                    </p>
                </li>
            </ul>
            <p v-if="plans.length === 0" class="py-4 text-[12.5px] text-slate-500">No plan yet. Make one below.</p>
        </PanelSection>

        <PanelSection title="New plan">
            <form class="space-y-3" @submit.prevent="submit">
                <div class="grid gap-3 sm:grid-cols-2">
                    <FormField label="Name" :error="form.errors.name">
                        <input v-model="form.name" type="text" :class="inputClass" placeholder="Business" />
                    </FormField>
                    <FormField label="Note" :error="form.errors.notes">
                        <input v-model="form.notes" type="text" :class="inputClass" placeholder="Optional" />
                    </FormField>
                </div>
                <div class="grid gap-3 sm:grid-cols-4">
                    <FormField v-for="key in keys" :key="key" :label="labels[key]" :error="form.errors[`limits.${key}`]">
                        <input v-model="form.limits[key]" type="number" min="0" :class="inputClass" :placeholder="String(defaults[key] ?? '')" />
                    </FormField>
                </div>
                <button type="submit" :disabled="form.processing" class="inline-flex items-center gap-1.5 rounded border border-[#1d6f9d] bg-gradient-to-b from-[#3d9ccd] to-[#2a87ba] px-4 py-2 text-[12.5px] font-semibold text-white disabled:opacity-60">
                    <Icon name="plus" :size="14" />
                    Create plan
                </button>
            </form>
        </PanelSection>
    </AppLayout>
</template>
