<script setup lang="ts">
import { router } from '@inertiajs/vue3';
import { ref } from 'vue';
import FormField from '@/components/ui/FormField.vue';
import Icon from '@/components/ui/Icon.vue';
import PanelSection from '@/components/ui/PanelSection.vue';
import AppLayout from '@/layouts/AppLayout.vue';

interface RedirectRow {
    id: number;
    from: string;
    to: string;
    code: number;
    active: boolean;
}

interface ErrorRow {
    code: number;
    size: number;
}

interface EnvRow {
    key: string;
    value: string;
    secret: boolean;
}

interface ScanRow {
    id: number;
    kind: string;
    target: string | null;
    status: string;
    infected: number;
    at: string | null;
}

const props = defineProps<{
    website: { id: number; domain: string; engine: string; phpVersion: string };
    redirects: RedirectRow[];
    errorPages: ErrorRow[];
    phpExtensions: string[];
    phpCatalog: string[];
    environment: EnvRow[];
    adminAllowIps: string[];
    modsecurity: boolean;
    throttleKbps: number | null;
    maintenance: { on: boolean; note: string | null; ips: string[]; supported: boolean };
    antivirus: ScanRow[];
    canManageHost: boolean;
    resourceLimits: {
        cpu_percent: number;
        memory_mb: number;
        processes: number;
        slice: string;
        path: string;
        exists: boolean;
    };
}>();

const inputClass =
    'w-full rounded-lg border border-slate-300 bg-white px-3 py-2 text-[13px] text-slate-900 shadow-sm outline-none transition placeholder:text-slate-400 focus:border-[#2a87ba] focus:ring-2 focus:ring-[#2a87ba]/20';

const redirect = ref({ from_path: '', to_url: '', status_code: '301' });
const errorPage = ref({ status_code: '404', body: '' });
const extensions = ref<string[]>([...props.phpExtensions]);
const envRows = ref<EnvRow[]>(props.environment.map((row) => ({ ...row })));
const allowIps = ref<string[]>(props.adminAllowIps.length ? [...props.adminAllowIps] : ['']);
const propagation = ref<Array<Record<string, unknown>> | null>(null);
const maintenanceOn = ref(props.maintenance.on);
const maintenanceNote = ref(props.maintenance.note ?? '');
const maintenanceIps = ref(props.maintenance.ips.join('\n'));

function addRedirect(): void {
    router.post(
        `/websites/${props.website.id}/redirects`,
        redirect.value,
        { preserveScroll: true, onSuccess: () => (redirect.value = { from_path: '', to_url: '', status_code: '301' }) },
    );
}

function removeRedirect(row: RedirectRow): void {
    router.delete(`/websites/${props.website.id}/redirects/${row.id}`, { preserveScroll: true });
}

function saveErrorPage(): void {
    router.post(`/websites/${props.website.id}/error-pages`, errorPage.value, { preserveScroll: true });
}

function removeErrorPage(row: ErrorRow): void {
    router.delete(`/websites/${props.website.id}/error-pages/${row.code}`, { preserveScroll: true });
}

function saveExtensions(): void {
    router.post(`/websites/${props.website.id}/php-extensions`, { extensions: extensions.value }, { preserveScroll: true });
}

function addEnvRow(): void {
    envRows.value.push({ key: '', value: '', secret: false });
}

function saveEnv(): void {
    const env: Record<string, string> = {};

    for (const row of envRows.value) {
        if (row.key.trim() === '') {
            continue;
        }

        if (row.secret && row.value === '********') {
            continue;
        }

        env[row.key.trim().toUpperCase()] = row.value;
    }

    router.put(`/websites/${props.website.id}/env`, { env }, { preserveScroll: true });
}

function saveAllowList(): void {
    const ips = allowIps.value.map((ip) => ip.trim()).filter((ip) => ip !== '');
    router.post(`/websites/${props.website.id}/admin-allow-list`, { ips }, { preserveScroll: true });
}

function toggleModSecurity(): void {
    router.post(`/websites/${props.website.id}/modsecurity`, { enabled: !props.modsecurity }, { preserveScroll: true });
}

async function checkPropagation(): Promise<void> {
    propagation.value = null;

    const response = await fetch(`/websites/${props.website.id}/dns/propagation`, {
        method: 'POST',
        headers: { 'X-Requested-With': 'XMLHttpRequest', 'X-CSRF-TOKEN': csrf() },
    });

    const body = await response.json();
    propagation.value = Array.isArray(body) ? body : (body.resolvers ?? [body]);
}

function scanSite(): void {
    router.post(`/websites/${props.website.id}/antivirus`, {}, { preserveScroll: true });
}

function saveMaintenance(): void {
    const ips = maintenanceIps.value
        .split('\n')
        .map((ip) => ip.trim())
        .filter((ip) => ip !== '');

    router.post(
        `/websites/${props.website.id}/maintenance`,
        { enabled: maintenanceOn.value, note: maintenanceNote.value, ips },
        { preserveScroll: true },
    );
}

function publishHost(): void {
    router.post(`/websites/${props.website.id}/publish-host`, {}, { preserveScroll: true });
}

function applyLimits(): void {
    router.post(`/websites/${props.website.id}/resource-limits`, {}, { preserveScroll: true });
}

function csrf(): string {
    const meta = document.querySelector('meta[name="csrf-token"]');

    return meta?.getAttribute('content') ?? '';
}
</script>

<template>
    <AppLayout :title="`Hosting settings for ${website.domain}`" subtitle="Redirects, error pages, PHP modules, the .env, access rules and the checks.">
        <template #actions>
            <button
                type="button"
                class="inline-flex items-center gap-1.5 rounded border border-[#1d6f9d] bg-gradient-to-b from-[#3d9ccd] to-[#2a87ba] px-3 py-1.5 text-[12px] font-semibold text-white shadow-sm"
                @click="publishHost"
            >
                <Icon name="upload" :size="14" />
                Apply to server
            </button>
        </template>

        <div class="mb-4 rounded-md border border-[#d8e0e7] bg-[#fbfcfd] px-3 py-2 text-[12px] text-slate-600">
            {{ website.domain }} · {{ website.engine }} · PHP {{ website.phpVersion }} ·
            {{ canManageHost ? 'The panel writes the files and reloads the servers.' : 'No root here, so the apply becomes one host task.' }}
        </div>

        <div class="grid items-start gap-4 lg:grid-cols-2">
            <PanelSection title="Redirects" :badge="`${redirects.length}`">
                <form class="mb-3 grid gap-2 sm:grid-cols-[1fr_1fr_80px_auto]" @submit.prevent="addRedirect">
                    <input v-model="redirect.from_path" :class="inputClass" placeholder="/old-page" />
                    <input v-model="redirect.to_url" :class="inputClass" placeholder="https://example.com/new" />
                    <input v-model="redirect.status_code" :class="inputClass" placeholder="301" />
                    <button type="submit" class="rounded border border-slate-300 bg-white px-3 py-2 text-[12px] font-medium text-slate-700">
                        Add
                    </button>
                </form>
                <ul v-if="redirects.length" class="divide-y divide-[#eef1f4] text-[12px]">
                    <li v-for="row in redirects" :key="row.id" class="flex items-center justify-between gap-2 py-1.5">
                        <span class="font-mono text-[11.5px]">{{ row.from }} → {{ row.to }} <span class="text-slate-400">{{ row.code }}</span></span>
                        <button type="button" class="text-slate-400 hover:text-rose-600" @click="removeRedirect(row)">
                            <Icon name="trash" :size="13" />
                        </button>
                    </li>
                </ul>
                <p v-else class="text-[12px] text-slate-500">No redirect yet.</p>
            </PanelSection>

            <PanelSection title="Error pages" :badge="`${errorPages.length}`">
                <div class="mb-3 grid gap-2 sm:grid-cols-[90px_1fr]">
                    <input v-model="errorPage.status_code" :class="inputClass" placeholder="404" />
                    <textarea v-model="errorPage.body" :class="inputClass" rows="3" placeholder="<h1>Page not found</h1>" />
                </div>
                <button type="button" class="mb-3 rounded border border-slate-300 bg-white px-3 py-1.5 text-[12px] font-medium text-slate-700" @click="saveErrorPage">
                    Save page
                </button>
                <ul v-if="errorPages.length" class="divide-y divide-[#eef1f4] text-[12px]">
                    <li v-for="row in errorPages" :key="row.code" class="flex items-center justify-between gap-2 py-1.5">
                        <span class="font-mono text-[11.5px]">{{ row.code }} · {{ row.size }} bytes</span>
                        <button type="button" class="text-slate-400 hover:text-rose-600" @click="removeErrorPage(row)">
                            <Icon name="trash" :size="13" />
                        </button>
                    </li>
                </ul>
                <p v-else class="text-[12px] text-slate-500">The server shows its own page.</p>
            </PanelSection>

            <PanelSection title="PHP modules" :badge="`${extensions.length} on`">
                <div class="grid grid-cols-3 gap-1.5 text-[12px] sm:grid-cols-5">
                    <label v-for="name in phpCatalog" :key="name" class="flex items-center gap-1.5 text-slate-700">
                        <input v-model="extensions" type="checkbox" :value="name" class="h-3.5 w-3.5 rounded border-slate-300" />
                        {{ name }}
                    </label>
                </div>
                <button type="button" class="mt-3 rounded border border-slate-300 bg-white px-3 py-1.5 text-[12px] font-medium text-slate-700" @click="saveExtensions">
                    Save modules
                </button>
            </PanelSection>

            <PanelSection title="Maintenance mode" :badge="maintenance.on ? 'closed' : 'open'">
                <p class="mb-2 text-[12px] text-slate-600">
                    A closed site answers 503 with a short page. Listed addresses still see the site.
                </p>
                <label class="flex items-center gap-2 text-[12px] text-slate-700">
                    <input v-model="maintenanceOn" type="checkbox" class="h-3.5 w-3.5 rounded border-slate-300" />
                    Close the site for visitors
                </label>
                <div class="mt-3 grid gap-2">
                    <FormField label="Note" hint="Plain text, shown on the maintenance page">
                        <input v-model="maintenanceNote" :class="inputClass" placeholder="Back in a few minutes." />
                    </FormField>
                    <FormField label="Addresses that still get in" hint="One address per line">
                        <textarea v-model="maintenanceIps" :class="inputClass" rows="2" placeholder="203.0.113.10" />
                    </FormField>
                </div>
                <button
                    type="button"
                    class="mt-3 rounded border border-slate-300 bg-white px-3 py-1.5 text-[12px] font-medium text-slate-700"
                    :disabled="!maintenance.supported"
                    @click="saveMaintenance"
                >
                    Save the switch
                </button>
                <p v-if="!maintenance.supported" class="mt-2 text-[11.5px] text-amber-800">
                    This site does not use the Nginx front, so it has no maintenance page.
                </p>
            </PanelSection>

            <PanelSection title="Access rules">
                <p class="mb-2 text-[12px] text-slate-600">
                    ModSecurity is <strong :class="modsecurity ? 'text-emerald-700' : 'text-slate-700'">{{ modsecurity ? 'on' : 'off' }}</strong>.
                </p>
                <button type="button" class="mb-4 rounded border border-slate-300 bg-white px-3 py-1.5 text-[12px] font-medium text-slate-700" @click="toggleModSecurity">
                    Turn {{ modsecurity ? 'off' : 'on' }}
                </button>

                <FormField label="wp-admin allow list" hint="One IP address per line. Empty allows every address.">
                    <textarea
                        :value="allowIps.join('\n')"
                        :class="inputClass"
                        rows="3"
                        placeholder="203.0.113.10"
                        @input="allowIps = ($event.target as HTMLTextAreaElement).value.split('\n')"
                    />
                </FormField>
                <button type="button" class="mt-2 rounded border border-slate-300 bg-white px-3 py-1.5 text-[12px] font-medium text-slate-700" @click="saveAllowList">
                    Save list
                </button>
            </PanelSection>

            <PanelSection title="Environment file" :badge="`${envRows.length} keys`">
                <div class="space-y-2">
                    <div v-for="(row, index) in envRows" :key="index" class="grid gap-2 sm:grid-cols-[1fr_1fr_auto]">
                        <input v-model="row.key" :class="inputClass" placeholder="APP_ENV" />
                        <input v-model="row.value" :class="inputClass" :type="row.secret ? 'password' : 'text'" placeholder="value" />
                        <button type="button" class="text-slate-400 hover:text-rose-600" @click="envRows.splice(index, 1)">
                            <Icon name="trash" :size="13" />
                        </button>
                    </div>
                </div>
                <div class="mt-3 flex gap-2">
                    <button type="button" class="rounded border border-slate-300 bg-white px-3 py-1.5 text-[12px] font-medium text-slate-700" @click="addEnvRow">
                        Add key
                    </button>
                    <button type="button" class="rounded border border-[#1d6f9d] bg-gradient-to-b from-[#3d9ccd] to-[#2a87ba] px-3 py-1.5 text-[12px] font-semibold text-white" @click="saveEnv">
                        Save .env
                    </button>
                </div>
            </PanelSection>

            <PanelSection title="Resource limits" :badge="`${resourceLimits.cpu_percent}% CPU`">
                <p class="text-[12px] text-slate-600">
                    Memory {{ resourceLimits.memory_mb }} MB · {{ resourceLimits.processes }} processes ·
                    PHP children are capped in the pool file.
                </p>
                <p class="mt-1 font-mono text-[11px] break-all text-slate-500">{{ resourceLimits.slice }}</p>
                <button
                    type="button"
                    class="mt-3 rounded border border-slate-300 bg-white px-3 py-1.5 text-[12px] font-medium text-slate-700"
                    @click="applyLimits"
                >
                    Apply limits to the server
                </button>
                <p class="mt-2 text-[11px] text-slate-500">
                    The slice caps cron jobs, shells and app units of this account. It becomes one
                    host task when the panel has no root.
                </p>
            </PanelSection>

            <PanelSection title="Checks">
                <div class="flex flex-wrap gap-2">
                    <button type="button" class="rounded border border-slate-300 bg-white px-3 py-1.5 text-[12px] font-medium text-slate-700" @click="checkPropagation">
                        Check DNS propagation
                    </button>
                    <button type="button" class="rounded border border-[#1d6f9d] bg-gradient-to-b from-[#3d9ccd] to-[#2a87ba] px-3 py-1.5 text-[12px] font-semibold text-white" @click="scanSite">
                        Scan for viruses
                    </button>
                </div>

                <ul v-if="propagation" class="mt-3 space-y-1 text-[11.5px] text-slate-600">
                    <li v-for="(row, index) in propagation" :key="index" class="font-mono">
                        {{ row.resolver ?? row.server ?? 'resolver' }} · {{ row.answer ?? row.status ?? row.ip ?? '' }}
                    </li>
                </ul>

                <ul v-if="antivirus.length" class="mt-3 divide-y divide-[#eef1f4] text-[12px]">
                    <li v-for="scan in antivirus" :key="scan.id" class="flex justify-between gap-2 py-1.5">
                        <span>{{ scan.target }} · {{ scan.status }}</span>
                        <span :class="scan.infected > 0 ? 'text-rose-600' : 'text-slate-500'">{{ scan.infected }} infected</span>
                    </li>
                </ul>
                <p v-else class="mt-3 text-[12px] text-slate-500">No scan yet.</p>
            </PanelSection>
        </div>
    </AppLayout>
</template>
