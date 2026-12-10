<script setup lang="ts">
import { router, useForm, usePage } from '@inertiajs/vue3';
import { computed, ref } from 'vue';
import FormField from '@/components/ui/FormField.vue';
import Icon from '@/components/ui/Icon.vue';
import PanelSection from '@/components/ui/PanelSection.vue';
import AppLayout from '@/layouts/AppLayout.vue';

interface HeldRow {
    id: number;
    sender: string | null;
    subject: string | null;
    score: number;
    sizeKb: number;
    at: string | null;
}

interface AccountRow {
    id: number;
    email: string;
    spamFilter: boolean;
    spamScore: number;
    held: HeldRow[];
}

interface MigrationRow {
    id: number;
    from: string;
    to: string | null;
    status: string;
    messages: number;
    expected: number;
    percent: number;
    accountId: number | null;
    resumed: string | null;
    started: string | null;
}

const props = defineProps<{
    accounts: AccountRow[];
    migrations: MigrationRow[];
}>();

const inputClass =
    'w-full rounded-lg border border-slate-300 bg-white px-3 py-2 text-[13px] text-slate-900 shadow-sm outline-none transition placeholder:text-slate-400 focus:border-[#2a87ba] focus:ring-2 focus:ring-[#2a87ba]/20';

const scores = ref<Record<number, string>>(
    Object.fromEntries(props.accounts.map((account) => [account.id, String(account.spamScore)])),
);
const migrating = ref<number | null>(null);
const migration = useForm({ source_host: '', source_port: '993', source_user: '', source_password: '' });
const report = useForm({ messages: '0', expected: '0', log: '', failed: false });
const page = usePage<{ flash?: { dryRun?: string[] } }>();
const plan = computed(() => page.props.flash?.dryRun ?? []);

function release(row: HeldRow): void {
    router.post(`/mail/quarantine/${row.id}/release`, {}, { preserveScroll: true });
}

function discard(row: HeldRow): void {
    if (window.confirm('Remove this held message for good?')) {
        router.post(`/mail/quarantine/${row.id}/discard`, {}, { preserveScroll: true });
    }
}

function saveScore(account: AccountRow): void {
    router.post(`/mail/${account.id}/spam-score`, { score: scores.value[account.id] }, { preserveScroll: true });
}

function scan(account: AccountRow): void {
    router.post(`/mail/${account.id}/antivirus`, {}, { preserveScroll: true });
}

function startMigration(account: AccountRow): void {
    migrating.value = account.id;
    migration.post(`/mail/${account.id}/migrate`, {
        preserveScroll: true,
        onSuccess: () => {
            migration.reset();
            migrating.value = null;
        },
    });
}

function previewMigration(account: AccountRow): void {
    migrating.value = account.id;
    migration.transform((data) => ({ ...data, dry_run: true })).post(`/mail/${account.id}/migrate`, {
        preserveScroll: true,
        onSuccess: () => {
            migration.transform((data) => data);
            migrating.value = null;
        },
    });
}

function saveReport(row: MigrationRow): void {
    report.post(`/mail/migrations/${row.id}/report`, { preserveScroll: true });
}

function resumeCopy(row: MigrationRow): void {
    router.post(`/mail/migrations/${row.id}/resume`, {}, { preserveScroll: true });
}

function verifyCopy(row: MigrationRow): void {
    router.post(`/mail/migrations/${row.id}/verify`, {}, { preserveScroll: true });
}
</script>

<template>
    <AppLayout title="Quarantine and mail copies" subtitle="Held spam for each mailbox, the score it uses, and copies from an old provider.">
        <div class="grid items-start gap-4 lg:grid-cols-[minmax(0,1fr)_360px]">
            <div class="space-y-4">
                <PanelSection v-for="account in accounts" :key="account.id" :title="account.email" :badge="`${account.held.length} held`">
                    <div class="mb-3 flex flex-wrap items-end gap-2">
                        <FormField label="Spam score" hint="1 is strict, 20 is loose">
                            <input v-model="scores[account.id]" type="number" min="1" max="20" :class="inputClass" />
                        </FormField>
                        <button type="button" class="rounded border border-slate-300 bg-white px-3 py-1.5 text-[12px] font-medium text-slate-700" @click="saveScore(account)">
                            Save score
                        </button>
                        <button type="button" class="rounded border border-slate-300 bg-white px-3 py-1.5 text-[12px] font-medium text-slate-700" @click="scan(account)">
                            Scan mailbox
                        </button>
                        <button type="button" class="rounded border border-[#1d6f9d] bg-gradient-to-b from-[#3d9ccd] to-[#2a87ba] px-3 py-1.5 text-[12px] font-semibold text-white" @click="startMigration(account)">
                            Copy old mail
                        </button>
                    </div>

                    <p v-if="!account.spamFilter" class="mb-2 text-[12px] text-amber-700">
                        The spam filter is off for this mailbox, so nothing is held.
                    </p>

                    <ul v-if="account.held.length" class="divide-y divide-[#eef1f4] text-[12px]">
                        <li v-for="row in account.held" :key="row.id" class="flex flex-wrap items-center justify-between gap-2 py-2 first:pt-0">
                            <div>
                                <p class="font-medium text-slate-700">{{ row.subject ?? 'No subject' }}</p>
                                <p class="text-[11px] text-slate-500">{{ row.sender ?? 'Unknown sender' }} · score {{ row.score }} · {{ row.sizeKb }} KB · {{ row.at }}</p>
                            </div>
                            <div class="flex gap-1">
                                <button type="button" class="rounded border border-slate-300 bg-white px-2.5 py-1 text-[11.5px] text-slate-700" @click="release(row)">
                                    Release
                                </button>
                                <button type="button" class="rounded border border-rose-200 bg-white px-2.5 py-1 text-[11.5px] text-rose-600" @click="discard(row)">
                                    <Icon name="trash" :size="12" />
                                </button>
                            </div>
                        </li>
                    </ul>
                    <p v-else class="text-[12px] text-slate-500">Nothing is held.</p>

                    <form
                        v-if="migrating === account.id"
                        class="mt-3 grid gap-2 rounded border border-slate-200 bg-[#fbfcfd] p-3 sm:grid-cols-2"
                        @submit.prevent="startMigration(account)"
                    >
                        <FormField label="Old mail server" :error="migration.errors.source_host">
                            <input v-model="migration.source_host" :class="inputClass" placeholder="mail.old-host.com" />
                        </FormField>
                        <FormField label="Port" :error="migration.errors.source_port">
                            <input v-model="migration.source_port" :class="inputClass" placeholder="993" />
                        </FormField>
                        <FormField label="Old address" :error="migration.errors.source_user">
                            <input v-model="migration.source_user" :class="inputClass" placeholder="name@old-host.com" />
                        </FormField>
                        <FormField label="Old password" :error="migration.errors.source_password">
                            <input v-model="migration.source_password" type="password" :class="inputClass" />
                        </FormField>
                        <div class="flex flex-wrap gap-2 sm:col-span-2">
                            <button type="button" :disabled="migration.processing" class="rounded border border-slate-300 bg-white px-3 py-1.5 text-[12px] font-medium text-slate-700" @click="previewMigration(account)">
                                Check the step
                            </button>
                            <button type="submit" :disabled="migration.processing" class="rounded border border-[#1d6f9d] bg-gradient-to-b from-[#3d9ccd] to-[#2a87ba] px-3 py-1.5 text-[12px] font-semibold text-white">
                                Start copy
                            </button>
                            <button type="button" class="rounded border border-slate-300 bg-white px-3 py-1.5 text-[12px] text-slate-600" @click="migrating = null">
                                Cancel
                            </button>
                        </div>
                    </form>
                </PanelSection>

                <div v-if="plan.length > 0" class="rounded border border-sky-200 bg-sky-50 px-3 py-2">
                    <p class="text-[11.5px] font-semibold text-sky-900">Nothing was copied. This step would run with both passwords hidden:</p>
                    <ul class="mt-1 space-y-0.5 font-mono text-[10.5px] break-all text-sky-800">
                        <li v-for="(line, index) in plan" :key="index">{{ line }}</li>
                    </ul>
                </div>

                <p v-if="accounts.length === 0" class="rounded border border-slate-200 bg-white px-3 py-6 text-center text-[12.5px] text-slate-500">
                    No mailbox yet.
                </p>
            </div>

            <PanelSection title="Mail copies" :badge="`${migrations.length}`">
                <ul v-if="migrations.length" class="divide-y divide-[#eef1f4] text-[12px]">
                    <li v-for="row in migrations" :key="row.id" class="space-y-1 py-2 first:pt-0 last:pb-0">
                        <p class="font-medium text-slate-700">{{ row.from }} → {{ row.to }}</p>
                        <p class="text-[11px] text-slate-500">
                            {{ row.status }} · {{ row.messages }} of {{ row.expected }} message(s) · {{ row.started }}
                        </p>
                        <div class="h-1.5 rounded bg-slate-100">
                            <div
                                class="h-1.5 rounded"
                                :class="row.percent >= 100 ? 'bg-emerald-500' : 'bg-[#2a87ba]'"
                                :style="{ width: `${row.percent}%` }"
                            />
                        </div>
                        <div class="flex flex-wrap items-end gap-2">
                            <input v-model="report.messages" :class="inputClass + ' max-w-[90px]'" placeholder="copied" />
                            <input v-model="report.expected" :class="inputClass + ' max-w-[90px]'" placeholder="old total" />
                            <button type="button" class="rounded border border-slate-300 bg-white px-2.5 py-1 text-[11.5px] text-slate-700" @click="saveReport(row)">
                                Record
                            </button>
                            <button type="button" class="rounded border border-slate-300 bg-white px-2.5 py-1 text-[11.5px] text-slate-700" @click="verifyCopy(row)">
                                Check counts
                            </button>
                            <button
                                v-if="row.status !== 'done' && row.status !== 'verified'"
                                type="button"
                                class="rounded border border-[#1d6f9d] bg-white px-2.5 py-1 text-[11.5px] font-medium text-[#1d6f9d]"
                                @click="resumeCopy(row)"
                            >
                                Continue copy
                            </button>
                        </div>
                    </li>
                </ul>
                <p v-else class="text-[12px] text-slate-500">No copy was started.</p>
            </PanelSection>
        </div>
    </AppLayout>
</template>
