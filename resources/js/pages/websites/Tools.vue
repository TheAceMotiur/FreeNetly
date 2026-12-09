<script setup lang="ts">
import { Link, router, useForm } from '@inertiajs/vue3';
import { computed, ref } from 'vue';
import FormField from '@/components/ui/FormField.vue';
import Icon from '@/components/ui/Icon.vue';
import PanelSection from '@/components/ui/PanelSection.vue';
import AppLayout from '@/layouts/AppLayout.vue';
import type {
    AppInstallRow,
    CronJobRow,
    DnsRecordRow,
    FileEntry,
    UsagePoint,
} from '@/types/panel';

const props = defineProps<{
    website: { id: number; domain: string; documentRoot: string; rootPath: string; sslEnabled: boolean };
    dns: {
        domain: string;
        nameservers: Array<string | null>;
        records: DnsRecordRow[];
        zonePath: string;
    };
    dnsTypes: string[];
    ssl: {
        status: string;
        issuer: string | null;
        expiresAt: string | null;
        daysLeft: number | null;
        lastError: string | null;
        certPath?: string | null;
        issuedAt?: string | null;
    } | null;
    files: { path: string; parent: string | null; entries: FileEntry[] };
    selectedFile: { path: string; content: string } | null;
    apps: AppInstallRow[];
    appTypes: Array<{ key: string; label: string }>;
    cron: CronJobRow[];
    usage: UsagePoint[];
    hostTasks: Array<{ id: number; kind: string; label: string; status: string; output: string | null; ranAt: string | null }>;
    canApplyToHost: boolean;
}>();

const inputClass =
    'w-full rounded-lg border border-slate-300 bg-white px-3 py-2 text-[13px] text-slate-900 shadow-sm outline-none transition placeholder:text-slate-400 focus:border-[#2a87ba] focus:ring-2 focus:ring-[#2a87ba]/20';

function toolsUrl(path: string | null = null, file: string | null = null): string {
    const query = new URLSearchParams();

    if (path !== null && path !== '') {
        query.set('path', path);
    }

    if (file !== null && file !== '') {
        query.set('file', file);
    }

    const suffix = query.toString();

    return `/websites/${props.website.id}/tools${suffix === '' ? '' : `?${suffix}`}`;
}

function directoryOf(path: string): string {
    const index = path.lastIndexOf('/');

    return index <= 0 ? '' : path.slice(0, index);
}

function sizeLabel(bytes: number): string {
    if (bytes < 1024) {
        return `${bytes} B`;
    }

    if (bytes < 1024 * 1024) {
        return `${(bytes / 1024).toFixed(1)} KB`;
    }

    return `${(bytes / 1024 / 1024).toFixed(1)} MB`;
}

/* DNS */
const dnsForm = useForm({
    name: '@',
    type: 'A',
    content: '',
    ttl: '3600',
    priority: '',
});

const editingRecord = ref<number | null>(null);

function editRecord(record: DnsRecordRow): void {
    editingRecord.value = record.id;
    dnsForm.name = record.name;
    dnsForm.type = record.type;
    dnsForm.content = record.content;
    dnsForm.ttl = String(record.ttl);
    dnsForm.priority = record.priority === null ? '' : String(record.priority);
}

function cancelRecord(): void {
    editingRecord.value = null;
    dnsForm.reset();
}

function saveRecord(): void {
    const options = {
        preserveScroll: true,
        onSuccess: () => {
            editingRecord.value = null;
            dnsForm.reset();
        },
    };

    if (editingRecord.value !== null) {
        dnsForm.put(`/websites/${props.website.id}/dns/${editingRecord.value}`, options);

        return;
    }

    dnsForm.post(`/websites/${props.website.id}/dns`, options);
}

function deleteRecord(record: DnsRecordRow): void {
    if (!window.confirm(`Delete the ${record.type} record ${record.name}?`)) {
        return;
    }

    router.delete(`/websites/${props.website.id}/dns/${record.id}`, { preserveScroll: true });
}

function publishZone(): void {
    router.post(`/websites/${props.website.id}/dns/publish`, {}, { preserveScroll: true });
}

function addDkim(): void {
    router.post(`/websites/${props.website.id}/dns/dkim`, {}, { preserveScroll: true });
}

/* SSL */
function requestCertificate(): void {
    router.post(`/websites/${props.website.id}/ssl`, {}, { preserveScroll: true });
}

function renewCertificate(): void {
    router.post(`/websites/${props.website.id}/ssl/renew`, {}, { preserveScroll: true });
}

function syncCertificate(): void {
    router.post(`/websites/${props.website.id}/ssl/sync`, {}, { preserveScroll: true });
}

/* Files */
const fileForm = useForm({ path: '', content: '' });

function openFile(entry: FileEntry): void {
    router.get(toolsUrl(directoryOf(entry.path), entry.path), {}, { preserveScroll: true, preserveState: true });
}

function saveFile(): void {
    fileForm.post(`/websites/${props.website.id}/files/write`, {
        preserveScroll: true,
    });
}

function deleteEntry(entry: FileEntry): void {
    if (!window.confirm(`Delete ${entry.name}? This cannot be undone.`)) {
        return;
    }

    router.post(
        `/websites/${props.website.id}/files/delete`,
        { path: entry.path },
        { preserveScroll: true },
    );
}

const uploadForm = useForm<{ file: File | null; directory: string }>({
    file: null,
    directory: props.files.path,
});

function chooseFile(event: Event): void {
    const input = event.target as HTMLInputElement;
    uploadForm.file = input.files?.[0] ?? null;
}

function upload(): void {
    uploadForm.post(`/websites/${props.website.id}/files/upload`, {
        preserveScroll: true,
        forceFormData: true,
        onSuccess: () => uploadForm.reset('file'),
    });
}

const folderForm = useForm({ path: '' });

function makeFolder(): void {
    folderForm.post(`/websites/${props.website.id}/files/mkdir`, {
        preserveScroll: true,
        onSuccess: () => folderForm.reset(),
    });
}

/* Apps */
const appForm = useForm({ app: props.appTypes[0]?.key ?? 'wordpress' });

function installApp(): void {
    appForm.post(`/websites/${props.website.id}/apps`, { preserveScroll: true });
}

function removeApp(app: AppInstallRow): void {
    if (!window.confirm(`Remove ${app.app} and its database?`)) {
        return;
    }

    router.delete(`/websites/${props.website.id}/apps/${app.id}`, { preserveScroll: true });
}

/* Cron */
const cronForm = useForm({ label: '', schedule: '0 3 * * *', command: '', enabled: true });
const editingCron = ref<number | null>(null);

function editCron(job: CronJobRow): void {
    editingCron.value = job.id;
    cronForm.label = job.label;
    cronForm.schedule = job.schedule;
    cronForm.command = job.command;
    cronForm.enabled = job.enabled;
}

function cancelCron(): void {
    editingCron.value = null;
    cronForm.reset();
}

function saveCron(): void {
    const options = {
        preserveScroll: true,
        onSuccess: () => {
            editingCron.value = null;
            cronForm.reset();
        },
    };

    if (editingCron.value !== null) {
        cronForm.put(`/websites/${props.website.id}/cron/${editingCron.value}`, options);

        return;
    }

    cronForm.post(`/websites/${props.website.id}/cron`, options);
}

function deleteCron(job: CronJobRow): void {
    if (!window.confirm(`Delete the cron job ${job.label}?`)) {
        return;
    }

    router.delete(`/websites/${props.website.id}/cron/${job.id}`, { preserveScroll: true });
}

function applyCrontab(): void {
    router.post(`/websites/${props.website.id}/cron/apply`, {}, { preserveScroll: true });
}

const maxBandwidth = computed(() => Math.max(1, ...props.usage.map((point) => point.bandwidth_mb)));
</script>

<template>
    <AppLayout
        :title="`${website.domain} tools`"
        subtitle="DNS records, certificates, files, one-click apps, cron jobs and usage for this website."
    >
        <template #actions>
            <Link
                :href="`/websites/${website.id}`"
                class="inline-flex items-center gap-1.5 rounded border border-slate-300 bg-white px-3 py-1.5 text-[12px] font-semibold text-slate-700 shadow-sm transition hover:bg-slate-50"
            >
                <Icon name="arrow-left" :size="14" />
                Website settings
            </Link>
        </template>

        <div class="mb-4 rounded border border-slate-200 bg-white px-3 py-2 text-[11.5px] text-slate-600">
            <p>
                Files live in <code class="font-mono">{{ website.rootPath }}</code>.
                <span v-if="!canApplyToHost">
                    Host changes are turned off here. DNS, mail, certificate and cron tasks stay
                    pending with the exact command until a root host runs the worker.
                </span>
            </p>
        </div>

        <div class="space-y-4">
            <PanelSection title="DNS zone" :badge="dns.records.length + ' records'">
                <div class="mb-3 flex flex-wrap items-center gap-4 text-[12px] text-slate-600">
                    <p>
                        Zone <strong class="font-semibold text-slate-800">{{ dns.domain }}</strong>
                    </p>
                    <p class="font-mono text-[11px]">NS {{ dns.nameservers[0] }} · {{ dns.nameservers[1] }}</p>
                    <p class="font-mono text-[11px] text-slate-400">{{ dns.zonePath }}</p>
                </div>

                <div class="-mx-4 -my-4 overflow-x-auto">
                    <table class="w-full text-left text-[12.5px]">
                        <thead class="border-b border-[#e0e6ec] bg-[#f7f9fb] text-[11px] tracking-wide text-slate-500 uppercase">
                            <tr>
                                <th class="px-4 py-2 font-semibold">Name</th>
                                <th class="px-3 py-2 font-semibold">Type</th>
                                <th class="px-3 py-2 font-semibold">Value</th>
                                <th class="px-3 py-2 font-semibold">TTL</th>
                                <th class="px-4 py-2 text-right font-semibold">Actions</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-[#eef1f4]">
                            <tr v-for="record in dns.records" :key="record.id" class="hover:bg-[#f5f9fc]">
                                <td class="px-4 py-2 font-mono text-[11.5px]">{{ record.name }}</td>
                                <td class="px-3 py-2 font-mono text-[11.5px]">{{ record.type }}</td>
                                <td class="max-w-[360px] truncate px-3 py-2 font-mono text-[11px] text-slate-600">
                                    <span v-if="record.priority !== null">{{ record.priority }} </span>{{ record.content }}
                                </td>
                                <td class="px-3 py-2 text-slate-500">{{ record.ttl }}</td>
                                <td class="px-4 py-2 text-right">
                                    <button type="button" class="text-[11.5px] font-medium text-[#1b7fb8] hover:underline" @click="editRecord(record)">
                                        Edit
                                    </button>
                                    <button type="button" class="ml-3 text-[11.5px] font-medium text-rose-600 hover:underline" @click="deleteRecord(record)">
                                        Delete
                                    </button>
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>

                <form class="mt-5 grid gap-3 sm:grid-cols-12" @submit.prevent="saveRecord">
                    <div class="sm:col-span-3">
                        <FormField label="Name" :error="dnsForm.errors.name">
                            <input v-model="dnsForm.name" type="text" :class="inputClass" placeholder="@" />
                        </FormField>
                    </div>
                    <div class="sm:col-span-2">
                        <FormField label="Type" :error="dnsForm.errors.type">
                            <select v-model="dnsForm.type" :class="inputClass">
                                <option v-for="type in dnsTypes" :key="type" :value="type">{{ type }}</option>
                            </select>
                        </FormField>
                    </div>
                    <div class="sm:col-span-4">
                        <FormField label="Value" :error="dnsForm.errors.content">
                            <input v-model="dnsForm.content" type="text" :class="inputClass" placeholder="203.0.113.10" />
                        </FormField>
                    </div>
                    <div class="sm:col-span-1">
                        <FormField label="TTL" :error="dnsForm.errors.ttl">
                            <input v-model="dnsForm.ttl" type="number" min="60" max="86400" :class="inputClass" />
                        </FormField>
                    </div>
                    <div class="sm:col-span-2">
                        <FormField label="Priority" :error="dnsForm.errors.priority">
                            <input
                                v-model="dnsForm.priority"
                                type="number"
                                min="0"
                                max="65535"
                                :class="inputClass"
                                placeholder="MX only"
                            />
                        </FormField>
                    </div>
                    <div class="flex flex-wrap items-end gap-2 sm:col-span-12">
                        <button
                            type="submit"
                            :disabled="dnsForm.processing"
                            class="rounded border border-[#1d6f9d] bg-gradient-to-b from-[#3d9ccd] to-[#2a87ba] px-3 py-1.5 text-[12px] font-semibold text-white shadow-sm transition hover:from-[#46a6d7] hover:to-[#2f91c5] disabled:opacity-60"
                        >
                            {{ editingRecord === null ? 'Add record' : 'Save record' }}
                        </button>
                        <button
                            v-if="editingRecord !== null"
                            type="button"
                            class="rounded border border-slate-300 bg-white px-3 py-1.5 text-[12px] font-medium text-slate-600"
                            @click="cancelRecord"
                        >
                            Cancel
                        </button>
                        <span class="mx-1 h-5 w-px bg-slate-200" />
                        <button
                            type="button"
                            class="rounded border border-slate-300 bg-white px-3 py-1.5 text-[12px] font-medium text-slate-700 hover:bg-slate-50"
                            @click="publishZone"
                        >
                            Publish zone
                        </button>
                        <button
                            type="button"
                            class="rounded border border-slate-300 bg-white px-3 py-1.5 text-[12px] font-medium text-slate-700 hover:bg-slate-50"
                            @click="addDkim"
                        >
                            Add DKIM key
                        </button>
                    </div>
                </form>
            </PanelSection>

            <PanelSection title="SSL certificate">
                <div v-if="ssl" class="mb-3 grid gap-2 text-[12.5px] text-slate-600 sm:grid-cols-4">
                    <p>Status: <strong class="font-semibold text-slate-800">{{ ssl.status }}</strong></p>
                    <p>Issuer: {{ ssl.issuer ?? '—' }}</p>
                    <p>Expires: {{ ssl.expiresAt ?? '—' }}</p>
                    <p>Days left: {{ ssl.daysLeft ?? '—' }}</p>
                </div>
                <p v-if="ssl?.issuedAt" class="mb-3 font-mono text-[11px] break-all text-slate-400">
                    {{ ssl.certPath }} · read {{ ssl.issuedAt }}
                </p>
                <p v-else class="mb-3 text-[12.5px] text-slate-500">No certificate was requested from this panel yet.</p>
                <p v-if="ssl?.lastError" class="mb-3 rounded border border-rose-200 bg-rose-50 px-3 py-2 text-[12px] text-rose-800">
                    {{ ssl.lastError }}
                </p>
                <div class="flex flex-wrap gap-2">
                    <button type="button" class="rounded border border-[#1d6f9d] bg-gradient-to-b from-[#3d9ccd] to-[#2a87ba] px-3 py-1.5 text-[12px] font-semibold text-white" @click="requestCertificate">
                        Request certificate
                    </button>
                    <button type="button" class="rounded border border-slate-300 bg-white px-3 py-1.5 text-[12px] font-medium text-slate-700" @click="renewCertificate">
                        Renew certificate
                    </button>
                    <button type="button" class="rounded border border-slate-300 bg-white px-3 py-1.5 text-[12px] font-medium text-slate-700" @click="syncCertificate">
                        Read certificate now
                    </button>
                </div>
                <p class="mt-2 text-[11px] text-slate-500">
                    certbot runs through a host task. The panel reads the certificate file after the
                    task and shows the real issuer and end date. Use the last button when the file
                    was written outside the panel.
                </p>
            </PanelSection>

            <PanelSection title="File manager" :badge="files.entries.length + ' items'">
                <div class="mb-2 flex flex-wrap items-center gap-2 text-[12px] text-slate-600">
                    <Link :href="toolsUrl()" class="font-medium text-[#1b7fb8] hover:underline">root</Link>
                    <template v-for="segment in files.path.split('/').filter(Boolean)" :key="segment">
                        <span class="text-slate-300">/</span>
                        <span class="font-mono text-[11.5px]">{{ segment }}</span>
                    </template>
                    <span class="ml-auto font-mono text-[11px] text-slate-400">{{ files.path || '/' }}</span>
                </div>

                <div class="-mx-4 -my-4 overflow-x-auto">
                    <table class="w-full text-left text-[12.5px]">
                        <thead class="border-b border-[#e0e6ec] bg-[#f7f9fb] text-[11px] tracking-wide text-slate-500 uppercase">
                            <tr>
                                <th class="px-4 py-2 font-semibold">Name</th>
                                <th class="px-3 py-2 font-semibold">Size</th>
                                <th class="px-3 py-2 font-semibold">Modified</th>
                                <th class="px-4 py-2 text-right font-semibold">Actions</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-[#eef1f4]">
                            <tr v-if="files.parent !== null" class="hover:bg-[#f5f9fc]">
                                <td class="px-4 py-2" colspan="4">
                                    <Link :href="toolsUrl(files.parent)" class="font-medium text-[#1b7fb8] hover:underline">.. up one folder</Link>
                                </td>
                            </tr>
                            <tr v-for="entry in files.entries" :key="entry.path" class="hover:bg-[#f5f9fc]">
                                <td class="px-4 py-2">
                                    <Link
                                        v-if="entry.directory"
                                        :href="toolsUrl(entry.path)"
                                        class="inline-flex items-center gap-1.5 font-medium text-[#1b7fb8] hover:underline"
                                    >
                                        <Icon name="folder" :size="13" />
                                        {{ entry.name }}
                                    </Link>
                                    <button
                                        v-else
                                        type="button"
                                        class="inline-flex items-center gap-1.5 font-mono text-[11.5px] text-slate-700 hover:text-[#1b7fb8]"
                                        @click="openFile(entry)"
                                    >
                                        <Icon name="file" :size="13" />
                                        {{ entry.name }}
                                    </button>
                                </td>
                                <td class="px-3 py-2 text-slate-500">{{ entry.directory ? '—' : sizeLabel(entry.size) }}</td>
                                <td class="px-3 py-2 text-[11.5px] text-slate-500">{{ new Date(entry.modified).toLocaleString() }}</td>
                                <td class="px-4 py-2 text-right">
                                    <button type="button" class="text-[11.5px] font-medium text-rose-600 hover:underline" @click="deleteEntry(entry)">
                                        Delete
                                    </button>
                                </td>
                            </tr>
                            <tr v-if="files.entries.length === 0">
                                <td colspan="4" class="px-4 py-6 text-center text-[12px] text-slate-500">
                                    This folder is empty. Upload a file or make a folder below.
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>

                <div class="mt-5 grid gap-4 lg:grid-cols-2">
                    <form class="rounded border border-slate-200 bg-[#fbfcfd] p-3" @submit.prevent="upload">
                        <p class="mb-2 text-[12px] font-semibold text-slate-700">Upload to {{ files.path || '/' }}</p>
                        <input type="file" class="block w-full text-[12px] text-slate-600" @change="chooseFile" />
                        <p v-if="uploadForm.errors.file" class="mt-1 text-[11px] text-rose-600">{{ uploadForm.errors.file }}</p>
                        <div class="mt-2 flex justify-end">
                            <button
                                type="submit"
                                :disabled="uploadForm.processing || uploadForm.file === null"
                                class="rounded border border-slate-300 bg-white px-3 py-1.5 text-[12px] font-medium text-slate-700 disabled:opacity-50"
                            >
                                Upload
                            </button>
                        </div>
                    </form>

                    <form class="rounded border border-slate-200 bg-[#fbfcfd] p-3" @submit.prevent="makeFolder">
                        <p class="mb-2 text-[12px] font-semibold text-slate-700">New folder</p>
                        <input v-model="folderForm.path" type="text" :class="inputClass" placeholder="assets" />
                        <p v-if="folderForm.errors.path" class="mt-1 text-[11px] text-rose-600">{{ folderForm.errors.path }}</p>
                        <div class="mt-2 flex justify-end">
                            <button
                                type="submit"
                                :disabled="folderForm.processing"
                                class="rounded border border-slate-300 bg-white px-3 py-1.5 text-[12px] font-medium text-slate-700 disabled:opacity-50"
                            >
                                Create
                            </button>
                        </div>
                    </form>
                </div>

                <form v-if="selectedFile" class="mt-4" @submit.prevent="saveFile">
                    <div class="mb-1 flex items-center justify-between">
                        <p class="font-mono text-[12px] font-semibold text-slate-700">{{ selectedFile.path }}</p>
                        <span class="text-[11px] text-slate-400">Edits save straight to the file</span>
                    </div>
                    <textarea
                        v-model="fileForm.content"
                        rows="14"
                        spellcheck="false"
                        class="w-full rounded border border-slate-300 bg-[#0f172a] px-3 py-2 font-mono text-[12px] text-slate-100 outline-none focus:border-[#2a87ba]"
                    />
                    <p v-if="fileForm.errors.content" class="mt-1 text-[11px] text-rose-600">{{ fileForm.errors.content }}</p>
                    <div class="mt-2 flex justify-end">
                        <button
                            type="submit"
                            :disabled="fileForm.processing"
                            class="rounded border border-[#1d6f9d] bg-gradient-to-b from-[#3d9ccd] to-[#2a87ba] px-3 py-1.5 text-[12px] font-semibold text-white disabled:opacity-60"
                        >
                            Save file
                        </button>
                    </div>
                </form>
            </PanelSection>

            <PanelSection title="One-click apps">
                <div class="mb-3 flex flex-wrap items-center gap-2">
                    <select v-model="appForm.app" :class="inputClass + ' max-w-[220px]'">
                        <option v-for="app in appTypes" :key="app.key" :value="app.key">{{ app.label }}</option>
                    </select>
                    <button
                        type="button"
                        class="rounded border border-[#1d6f9d] bg-gradient-to-b from-[#3d9ccd] to-[#2a87ba] px-3 py-2 text-[12px] font-semibold text-white"
                        @click="installApp"
                    >
                        Install app
                    </button>
                </div>

                <ul v-if="apps.length > 0" class="divide-y divide-[#eef1f4] text-[12.5px]">
                    <li v-for="app in apps" :key="app.id" class="flex flex-wrap items-center justify-between gap-2 py-2 first:pt-0 last:pb-0">
                        <div>
                            <p class="font-medium text-slate-800">
                                {{ app.app }} <span class="text-[11px] text-slate-400">· {{ app.status }}</span>
                            </p>
                            <p class="text-[11px] text-slate-500">
                                Database {{ app.database ?? '—' }}
                                <span v-if="app.adminUrl"> · <a :href="app.adminUrl" class="text-[#1b7fb8] hover:underline" target="_blank" rel="noreferrer">Admin</a></span>
                            </p>
                        </div>
                        <button type="button" class="text-[11.5px] font-medium text-rose-600 hover:underline" @click="removeApp(app)">
                            Remove
                        </button>
                    </li>
                </ul>
                <p v-else class="text-[12px] text-slate-500">
                    No app installed. The panel makes the database and queues the wp-cli command;
                    the host runs it.
                </p>
            </PanelSection>

            <PanelSection title="Cron jobs" :badge="`${cron.length}`">
                <div class="-mx-4 -my-4 overflow-x-auto">
                    <table class="w-full text-left text-[12.5px]">
                        <thead class="border-b border-[#e0e6ec] bg-[#f7f9fb] text-[11px] tracking-wide text-slate-500 uppercase">
                            <tr>
                                <th class="px-4 py-2 font-semibold">Label</th>
                                <th class="px-3 py-2 font-semibold">Schedule</th>
                                <th class="px-3 py-2 font-semibold">Command</th>
                                <th class="px-3 py-2 font-semibold">State</th>
                                <th class="px-4 py-2 text-right font-semibold">Actions</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-[#eef1f4]">
                            <tr v-for="job in cron" :key="job.id" class="hover:bg-[#f5f9fc]">
                                <td class="px-4 py-2 font-medium text-slate-800">{{ job.label }}</td>
                                <td class="px-3 py-2 font-mono text-[11.5px]">{{ job.schedule }}</td>
                                <td class="max-w-[320px] truncate px-3 py-2 font-mono text-[11px] text-slate-600">{{ job.command }}</td>
                                <td class="px-3 py-2 text-slate-600">{{ job.enabled ? 'on' : 'off' }}</td>
                                <td class="px-4 py-2 text-right">
                                    <button type="button" class="text-[11.5px] font-medium text-[#1b7fb8] hover:underline" @click="editCron(job)">Edit</button>
                                    <button type="button" class="ml-3 text-[11.5px] font-medium text-rose-600 hover:underline" @click="deleteCron(job)">Delete</button>
                                </td>
                            </tr>
                            <tr v-if="cron.length === 0">
                                <td colspan="5" class="px-4 py-6 text-center text-[12px] text-slate-500">No cron job yet.</td>
                            </tr>
                        </tbody>
                    </table>
                </div>

                <form class="mt-5 grid gap-3 sm:grid-cols-12" @submit.prevent="saveCron">
                    <div class="sm:col-span-3">
                        <FormField label="Label" :error="cronForm.errors.label">
                            <input v-model="cronForm.label" type="text" :class="inputClass" placeholder="Nightly backup" />
                        </FormField>
                    </div>
                    <div class="sm:col-span-3">
                        <FormField label="Schedule" :error="cronForm.errors.schedule" hint="minute hour day month weekday">
                            <input v-model="cronForm.schedule" type="text" :class="inputClass" />
                        </FormField>
                    </div>
                    <div class="sm:col-span-6">
                        <FormField label="Command" :error="cronForm.errors.command">
                            <input v-model="cronForm.command" type="text" :class="inputClass" placeholder="/usr/bin/php /home/user/site/cron.php" />
                        </FormField>
                    </div>
                    <div class="flex flex-wrap items-end gap-2 sm:col-span-12">
                        <button
                            type="submit"
                            :disabled="cronForm.processing"
                            class="rounded border border-[#1d6f9d] bg-gradient-to-b from-[#3d9ccd] to-[#2a87ba] px-3 py-1.5 text-[12px] font-semibold text-white disabled:opacity-60"
                        >
                            {{ editingCron === null ? 'Add job' : 'Save job' }}
                        </button>
                        <button v-if="editingCron !== null" type="button" class="rounded border border-slate-300 bg-white px-3 py-1.5 text-[12px] text-slate-600" @click="cancelCron">
                            Cancel
                        </button>
                        <label class="flex items-center gap-1.5 text-[12px] text-slate-600">
                            <input v-model="cronForm.enabled" type="checkbox" class="h-3.5 w-3.5 rounded border-slate-300" />
                            Enabled
                        </label>
                        <span class="mx-1 h-5 w-px bg-slate-200" />
                        <button type="button" class="rounded border border-slate-300 bg-white px-3 py-1.5 text-[12px] font-medium text-slate-700" @click="applyCrontab">
                            Apply crontab
                        </button>
                    </div>
                </form>
            </PanelSection>

            <div class="grid gap-4 lg:grid-cols-2">
                <PanelSection title="Usage, last 14 days" :badge="`${usage.length} days`">
                    <ul v-if="usage.length > 0" class="space-y-1.5 text-[12px]">
                        <li v-for="point in usage" :key="point.captured_on" class="flex items-center gap-2">
                            <span class="w-[86px] shrink-0 font-mono text-[11px] text-slate-500">{{ point.captured_on }}</span>
                            <span class="h-2 rounded-full bg-[#2a87ba]" :style="{ width: `${Math.max(2, (point.bandwidth_mb / maxBandwidth) * 60)}%` }" />
                            <span class="text-slate-600">{{ point.bandwidth_mb }} MB · {{ point.visits }} hits</span>
                        </li>
                    </ul>
                    <p v-else class="text-[12px] text-slate-500">
                        No usage row yet. The scheduler runs <code class="font-mono">panel:collect-usage</code>
                        each night and reads the access log of this site.
                    </p>
                </PanelSection>

                <PanelSection title="Host tasks for this site" :badge="`${hostTasks.length}`">
                    <ul v-if="hostTasks.length > 0" class="divide-y divide-[#eef1f4] text-[12px]">
                        <li v-for="task in hostTasks" :key="task.id" class="py-1.5 first:pt-0 last:pb-0">
                            <div class="flex items-center justify-between gap-2">
                                <span class="text-slate-700">#{{ task.id }} {{ task.label }}</span>
                                <span class="rounded bg-slate-100 px-1.5 py-0.5 text-[10.5px] font-medium text-slate-600">{{ task.status }}</span>
                            </div>
                            <p v-if="task.output" class="mt-0.5 text-[11px] text-slate-500">{{ task.output }}</p>
                        </li>
                    </ul>
                    <p v-else class="text-[12px] text-slate-500">No host task for this site yet.</p>
                </PanelSection>
            </div>
        </div>
    </AppLayout>
</template>
