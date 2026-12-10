<script setup lang="ts">
import { useForm } from '@inertiajs/vue3';
import FormField from '@/components/ui/FormField.vue';
import Icon from '@/components/ui/Icon.vue';
import PanelSection from '@/components/ui/PanelSection.vue';
import AppLayout from '@/layouts/AppLayout.vue';

const props = defineProps<{
    accounts: Array<{ id: number; label: string }>;
    formats: string[];
}>();

const form = useForm<{ archive: File | null; account_id: string; dry_run: boolean }>({
    archive: null,
    account_id: '',
    dry_run: false,
});

const inputClass =
    'w-full rounded-lg border border-slate-300 bg-white px-3 py-2 text-[13px] text-slate-900 shadow-sm outline-none transition focus:border-[#2a87ba] focus:ring-2 focus:ring-[#2a87ba]/20';

function submit(dryRun = false): void {
    form.dry_run = dryRun;
    form.post('/admin/import', { forceFormData: true, preserveScroll: true });
}
</script>

<template>
    <AppLayout title="Import accounts" subtitle="Move sites and mail in from a cPanel or DirectAdmin backup archive.">
        <PanelSection title="Archive">
            <form class="max-w-xl space-y-4" @submit.prevent="submit(false)">
                <FormField label="Backup file" :error="form.errors.archive" :hint="formats.join(' or ')">
                    <input type="file" accept=".tar,.tar.gz,.tgz,.gz" class="text-[12.5px]" @input="form.archive = ($event.target as HTMLInputElement).files?.[0] ?? null" />
                </FormField>
                <FormField label="Put the sites on this account" :error="form.errors.account_id">
                    <select v-model="form.account_id" :class="inputClass">
                        <option value="">Choose an account</option>
                        <option v-for="account in accounts" :key="account.id" :value="String(account.id)">
                            {{ account.label }}
                        </option>
                    </select>
                </FormField>
                <div class="flex flex-wrap gap-2">
                    <button type="button" :disabled="form.processing" class="rounded border border-slate-300 bg-white px-4 py-2 text-[12.5px] font-medium text-slate-700 disabled:opacity-60" @click="submit(true)">
                        Check the archive
                    </button>
                    <button type="submit" :disabled="form.processing" class="inline-flex items-center gap-1.5 rounded border border-[#1d6f9d] bg-gradient-to-b from-[#3d9ccd] to-[#2a87ba] px-4 py-2 text-[12.5px] font-semibold text-white disabled:opacity-60">
                        <Icon name="upload" :size="14" />
                        Import archive
                    </button>
                </div>
                <p class="text-[11px] text-slate-500">
                    "Check the archive" reads the file and changes nothing. Use it before the first import.
                </p>
            </form>
            <p class="mt-4 text-[11.5px] text-slate-500">
                The panel reads the domains and mailboxes it finds. Databases, cron jobs and certificates stay out.
                For an archive with one domain, the files move into the site folder.
            </p>
        </PanelSection>
    </AppLayout>
</template>
