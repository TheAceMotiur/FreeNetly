<script setup lang="ts">
import { router, useForm, usePage } from '@inertiajs/vue3';
import { computed, ref } from 'vue';
import FormField from '@/components/ui/FormField.vue';
import Icon from '@/components/ui/Icon.vue';
import PanelSection from '@/components/ui/PanelSection.vue';
import AppLayout from '@/layouts/AppLayout.vue';

const props = defineProps<{
    website: { id: number; domain: string };
    runtime: {
        runtime: string;
        version: string | null;
        port: number | null;
        root: string | null;
        command: string | null;
        env: Record<string, string>;
        phpVersion: string;
        phpExtensions: string[];
        available: Record<string, Array<{ value: string; label: string }>>;
        phpExtensionsAvailable: string[];
        unitPath: string;
        proxyPath: string;
    };
    security: { waf: boolean; hotlink: boolean; dirAuth: { user: string } | null; scan: Array<{ level: string; message: string }> | null; scanAt: string | null };
    git: { repo: string | null; branch: string; webhookUrl: string | null; secret: string | null; deployments: Array<{ id: number; commit: string | null; branch: string; status: string; output: string | null; at: string | null }> };
    staging: { isStaging: boolean; liveDomain: string | null; staging: Array<{ id: number; domain: string }> };
    deliverability: { score: number; grade: string; checks: Array<{ name: string; pass: boolean; message: string; fix: string; action: string | null }>; note: string };
    addresses: { dedicatedIp: string | null; ipv6: string | null; pool: { ipv4: string[]; ipv6: string[] } };
    backups: { targets: Array<{ id: number; kind: string; active: boolean; summary: string }>; rows: Array<{ id: number; filename: string; size: string; at: string | null }> };
    trash: string[];
    alerts: Array<{ id: number; message: string; level: string; at: string | null; read: boolean }>;
}>();

const inputClass =
    'w-full rounded-lg border border-slate-300 bg-white px-3 py-2 text-[13px] text-slate-900 shadow-sm outline-none transition focus:border-[#2a87ba] focus:ring-2 focus:ring-[#2a87ba]/20';

const url = (suffix = ''): string => `/websites/${props.website.id}/advanced${suffix}`;
const post = (path: string, data: Record<string, string | number | boolean | string[]> = {}): void => {
    router.post(path, data, { preserveScroll: true });
};

/* Runtime */
const phpForm = useForm({
    php_version: props.runtime.phpVersion,
    php_extensions: [...props.runtime.phpExtensions],
});
const appForm = useForm({
    runtime: props.runtime.runtime === 'python' ? 'python' : 'node',
    runtime_version: props.runtime.version ?? (props.runtime.runtime === 'python' ? '3.12' : '22'),
    app_port: props.runtime.port ? String(props.runtime.port) : '3000',
    app_root: props.runtime.root ?? '',
    app_command: props.runtime.command ?? '',
    env: Object.entries(props.runtime.env).map(([key, value]) => `${key}=${value}`).join('\n'),
});

function savePhp(): void {
    phpForm.post(`/websites/${props.website.id}/runtime/php`, { preserveScroll: true });
}

function saveApp(): void {
    const env: Record<string, string> = {};
    appForm.env.split('\n').forEach((line) => {
        const [key, ...rest] = line.split('=');
        if (key && rest.length > 0) env[key.trim()] = rest.join('=').trim();
    });
    appForm.transform((data) => ({ ...data, env, app_port: Number(data.app_port) })).post(`/websites/${props.website.id}/runtime/app`, {
        preserveScroll: true,
        onSuccess: () => appForm.transform((data) => data),
    });
}

/* Security */
const securityForm = useForm({
    waf: props.security.waf,
    hotlink: props.security.hotlink,
    auth_user: '',
    auth_password: '',
});
function saveSecurity(): void {
    securityForm.post(`/websites/${props.website.id}/security`, { preserveScroll: true });
}

/* Git */
const gitForm = useForm({ repo: props.git.repo ?? '', branch: props.git.branch });
function connectGit(): void {
    gitForm.post(`/websites/${props.website.id}/git`, { preserveScroll: true });
}
function deployGit(): void {
    post(`/websites/${props.website.id}/git/deploy`);
}
function switchBranchGit(): void {
    const branch = window.prompt('Branch to switch to:', props.git.branch);
    if (branch) post(`/websites/${props.website.id}/git/branch`, { branch });
}
function rollbackGit(): void {
    const commit = window.prompt('Commit hash to roll back to (7 to 40 characters):');
    if (commit) post(`/websites/${props.website.id}/git/rollback`, { commit });
}
function disconnectGit(): void {
    if (window.confirm('Remove the repository from this site?')) {
        router.delete(`/websites/${props.website.id}/git`, { preserveScroll: true });
    }
}

/* Staging */
const page = usePage<{ flash?: { dryRun?: string[] } }>();
const pushPlan = computed(() => page.props.flash?.dryRun ?? []);
const filesOnly = ref(false);

function previewStaging(): void {
    post(`/websites/${props.website.id}/staging/preview`, { files_only: filesOnly.value });
}

function createStaging(): void {
    if (window.confirm('Make a staging copy of this site?')) post(`/websites/${props.website.id}/staging`);
}
function pushStaging(): void {
    if (window.confirm('Push the staging files to the live site? A backup is taken first.')) {
        post(`/websites/${props.website.id}/staging/push`, { files_only: filesOnly.value });
    }
}
function removeStaging(id: number): void {
    if (window.confirm('Remove this staging site from the panel?')) {
        router.delete(`/websites/${id}/staging`, { preserveScroll: true });
    }
}

/* Deliverability */
function fix(check: string): void {
    post(`/websites/${props.website.id}/deliverability/fix`, { check });
}

/* Addresses */
const ipForm = useForm({ dedicated_ip: props.addresses.dedicatedIp ?? '', ipv6: props.addresses.ipv6 ?? '' });
function saveIps(): void {
    ipForm.post(`/websites/${props.website.id}/addresses`, { preserveScroll: true });
}

/* Backups */
const targetForm = useForm({ kind: 's3', bucket: '', region: '', host: '', path: '' });
function saveTarget(): void {
    targetForm.post(`/websites/${props.website.id}/backup-targets`, { preserveScroll: true });
}
function verifyBackup(id: number): void {
    post(`/websites/${props.website.id}/backups/${id}/verify`);
}
function restoreNew(id: number): void {
    const domain = window.prompt('New domain for the restored copy:');
    if (domain) post(`/websites/${props.website.id}/backups/${id}/restore-new`, { domain });
}
function removeTarget(id: number): void {
    if (window.confirm('Remove this backup target?')) {
        router.delete(`/websites/${props.website.id}/backup-targets/${id}`, { preserveScroll: true });
    }
}

/* Files */
const search = ref('');
const results = ref<Array<{ name: string; path: string; match: string }>>([]);
async function runSearch(): Promise<void> {
    const response = await fetch(`/websites/${props.website.id}/files/search?q=${encodeURIComponent(search.value)}`, {
        headers: { Accept: 'application/json' },
    });
    const data = (await response.json()) as { results?: Array<{ name: string; path: string; match: string }>; error?: string };
    results.value = data.results ?? [];
    if (data.error) window.alert(data.error);
}
function compress(): void {
    const paths = window.prompt('Files or folders to zip, comma separated (for example: index.php, css):');
    if (!paths) return;
    const archive = window.prompt('Archive name (for example: site.zip):') ?? 'site.zip';
    post(`/websites/${props.website.id}/files/compress`, { paths: paths.split(',').map((p) => p.trim()), archive });
}
function extract(): void {
    const archive = window.prompt('Zip file to extract (for example: site.zip):');
    if (archive) post(`/websites/${props.website.id}/files/extract`, { archive });
}
function chmod(): void {
    const path = window.prompt('File or folder path:');
    const mode = window.prompt('Permission (for example 644 or 755):');
    if (path && mode) post(`/websites/${props.website.id}/files/chmod`, { path, mode });
}
function trash(): void {
    const path = window.prompt('File or folder to move to the trash:');
    if (path) post(`/websites/${props.website.id}/files/trash`, { path });
}
function restoreTrash(name: string): void {
    post(`/websites/${props.website.id}/files/trash/${encodeURIComponent(name)}/restore`);
}

function readAlerts(): void {
    post('/alerts/read');
}
</script>

<template>
    <AppLayout :title="`Advanced tools for ${website.domain}`" subtitle="Runtime, security, git, staging, mail DNS, addresses, backups and files.">
        <div class="grid gap-4 xl:grid-cols-2">
            <PanelSection title="Application runtime" :badge="runtime.runtime">
                <form class="mb-4 grid gap-2 sm:grid-cols-3" @submit.prevent="savePhp">
                    <FormField label="PHP version" :error="phpForm.errors.php_version">
                        <select v-model="phpForm.php_version" :class="inputClass">
                            <option v-for="option in runtime.available.php" :key="option.value" :value="option.value">{{ option.label }}</option>
                        </select>
                    </FormField>
                    <div class="sm:col-span-2 flex items-end">
                        <button type="submit" :disabled="phpForm.processing" class="rounded border border-slate-300 bg-white px-3 py-1.5 text-[12px] font-medium text-slate-700">Save PHP pool</button>
                    </div>
                    <div class="sm:col-span-3 flex flex-wrap gap-x-4 gap-y-1">
                        <label v-for="extension in runtime.phpExtensionsAvailable" :key="extension" class="inline-flex items-center gap-1.5 text-[12px] text-slate-600">
                            <input v-model="phpForm.php_extensions" type="checkbox" :value="extension" class="h-3.5 w-3.5 rounded border-slate-300" />
                            {{ extension }}
                        </label>
                    </div>
                </form>

                <form class="grid gap-2 sm:grid-cols-2" @submit.prevent="saveApp">
                    <FormField label="Runtime" :error="appForm.errors.runtime">
                        <select v-model="appForm.runtime" :class="inputClass">
                            <option value="node">Node.js</option>
                            <option value="python">Python</option>
                        </select>
                    </FormField>
                    <FormField label="Version" :error="appForm.errors.runtime_version">
                        <select v-model="appForm.runtime_version" :class="inputClass">
                            <option v-for="option in runtime.available[appForm.runtime]" :key="option.value" :value="option.value">{{ option.label }}</option>
                        </select>
                    </FormField>
                    <FormField label="Port" :error="appForm.errors.app_port">
                        <input v-model="appForm.app_port" type="number" min="1024" max="65535" :class="inputClass" />
                    </FormField>
                    <FormField label="App folder" :error="appForm.errors.app_root" hint="Empty means the site root">
                        <input v-model="appForm.app_root" type="text" :class="inputClass" placeholder="app" />
                    </FormField>
                    <FormField label="Start command" :error="appForm.errors.app_command" class="sm:col-span-2">
                        <input v-model="appForm.app_command" type="text" :class="inputClass" placeholder="npm start" />
                    </FormField>
                    <FormField label="Environment" :error="appForm.errors.env" hint="One KEY=value per line" class="sm:col-span-2">
                        <textarea v-model="appForm.env" rows="3" :class="inputClass" placeholder="APP_ENV=production" />
                    </FormField>
                    <div class="sm:col-span-2 flex gap-2">
                        <button type="submit" :disabled="appForm.processing" class="rounded border border-[#1d6f9d] bg-gradient-to-b from-[#3d9ccd] to-[#2a87ba] px-3 py-1.5 text-[12px] font-semibold text-white">Save app</button>
                        <button type="button" class="rounded border border-slate-300 bg-white px-3 py-1.5 text-[12px] font-medium text-slate-700" @click="post(`/websites/${website.id}/runtime/stop`)">Stop app</button>
                    </div>
                </form>
                <p class="mt-2 text-[11px] text-slate-500">Files: <span class="font-mono">{{ runtime.proxyPath }}</span>. A root host worker must copy them to Apache and systemd.</p>
            </PanelSection>

            <PanelSection title="Security" :badge="security.waf ? 'WAF on' : 'WAF off'">
                <form class="mb-3 space-y-2" @submit.prevent="saveSecurity">
                    <label class="flex items-center gap-2 text-[12.5px] text-slate-700">
                        <input v-model="securityForm.waf" type="checkbox" class="h-3.5 w-3.5 rounded border-slate-300" />
                        Web application firewall (ModSecurity rules)
                    </label>
                    <label class="flex items-center gap-2 text-[12.5px] text-slate-700">
                        <input v-model="securityForm.hotlink" type="checkbox" class="h-3.5 w-3.5 rounded border-slate-300" />
                        Block hotlinked images and files
                    </label>
                    <div class="grid gap-2 sm:grid-cols-2">
                        <FormField label="Folder password: user" :error="securityForm.errors.auth_user">
                            <input v-model="securityForm.auth_user" type="text" :class="inputClass" :placeholder="security.dirAuth?.user ?? 'Optional'" />
                        </FormField>
                        <FormField label="Password" :error="securityForm.errors.auth_password">
                            <input v-model="securityForm.auth_password" type="password" :class="inputClass" placeholder="Minimum 8 characters" />
                        </FormField>
                    </div>
                    <button type="submit" :disabled="securityForm.processing" class="rounded border border-slate-300 bg-white px-3 py-1.5 text-[12px] font-medium text-slate-700">Save rules</button>
                </form>

                <div class="flex items-center justify-between border-t border-slate-100 pt-2">
                    <p class="text-[12px] text-slate-600">Malware scan</p>
                    <button type="button" class="rounded border border-slate-300 bg-white px-3 py-1.5 text-[12px] font-medium text-slate-700" @click="post(`/websites/${website.id}/security/scan`)">Scan files</button>
                </div>
                <p v-if="security.scanAt" class="mt-1 text-[11px] text-slate-500">Last scan {{ security.scanAt }}</p>
                <ul v-if="security.scan?.length" class="mt-2 max-h-44 space-y-1 overflow-auto text-[11.5px]">
                    <li v-for="(finding, index) in security.scan" :key="index" :class="finding.level === 'high' ? 'text-rose-600' : finding.level === 'ok' ? 'text-emerald-600' : 'text-amber-600'">
                        {{ finding.message }}
                    </li>
                </ul>
            </PanelSection>

            <PanelSection title="Git deploy" :badge="git.repo ? git.branch : 'not connected'">
                <form class="grid gap-2 sm:grid-cols-3" @submit.prevent="connectGit">
                    <FormField label="Repository" :error="gitForm.errors.repo" class="sm:col-span-2">
                        <input v-model="gitForm.repo" type="text" :class="inputClass" placeholder="https://github.com/you/site.git" />
                    </FormField>
                    <FormField label="Branch" :error="gitForm.errors.branch">
                        <input v-model="gitForm.branch" type="text" :class="inputClass" placeholder="main" />
                    </FormField>
                    <div class="sm:col-span-3 flex flex-wrap gap-2">
                        <button type="submit" :disabled="gitForm.processing" class="rounded border border-slate-300 bg-white px-3 py-1.5 text-[12px] font-medium text-slate-700">Save repository</button>
                        <button v-if="git.repo" type="button" class="rounded border border-[#1d6f9d] bg-gradient-to-b from-[#3d9ccd] to-[#2a87ba] px-3 py-1.5 text-[12px] font-semibold text-white" @click="deployGit">Deploy now</button>
                        <button v-if="git.repo" type="button" class="rounded border border-slate-300 bg-white px-3 py-1.5 text-[12px] font-medium text-slate-700" @click="rollbackGit">Roll back</button>
                        <button v-if="git.repo" type="button" class="rounded border border-slate-300 bg-white px-3 py-1.5 text-[12px] font-medium text-slate-700" @click="switchBranchGit">Switch branch</button>
                        <button v-if="git.repo" type="button" class="rounded border border-slate-300 bg-white px-3 py-1.5 text-[12px] font-medium text-rose-600" @click="disconnectGit">Remove</button>
                    </div>
                </form>
                <p v-if="git.webhookUrl" class="mt-2 break-all text-[11px] text-slate-500">
                    Webhook: <span class="font-mono">{{ git.webhookUrl }}</span><br />
                    Secret: <span class="font-mono">{{ git.secret }}</span>
                </p>
                <ul v-if="git.deployments.length" class="mt-2 divide-y divide-[#eef1f4] text-[11.5px]">
                    <li v-for="deployment in git.deployments" :key="deployment.id" class="py-1.5">
                        <span class="font-mono">{{ deployment.commit ?? deployment.branch }}</span> · {{ deployment.status }} · {{ deployment.at }}
                    </li>
                </ul>
            </PanelSection>

            <PanelSection title="Staging" :badge="staging.isStaging ? 'staging copy' : `${staging.staging.length} copy`">
                <p v-if="staging.isStaging" class="mb-2 text-[12px] text-slate-600">This site is a staging copy of <span class="font-mono">{{ staging.liveDomain }}</span>.</p>
                <div class="flex flex-wrap items-center gap-2">
                    <button v-if="!staging.isStaging" type="button" class="rounded border border-slate-300 bg-white px-3 py-1.5 text-[12px] font-medium text-slate-700" @click="createStaging">Make staging copy</button>
                    <template v-if="staging.isStaging">
                        <button type="button" class="rounded border border-slate-300 bg-white px-3 py-1.5 text-[12px] font-medium text-slate-700" @click="previewStaging">Check the push</button>
                        <button type="button" class="rounded border border-[#1d6f9d] bg-gradient-to-b from-[#3d9ccd] to-[#2a87ba] px-3 py-1.5 text-[12px] font-semibold text-white" @click="pushStaging">Push to live</button>
                        <label class="flex items-center gap-1.5 text-[12px] text-slate-600">
                            <input v-model="filesOnly" type="checkbox" class="h-3.5 w-3.5 rounded border-slate-300" />
                            Files only, keep the live database
                        </label>
                    </template>
                </div>

                <div v-if="pushPlan.length > 0" class="mt-3 rounded border border-sky-200 bg-sky-50 px-3 py-2">
                    <p class="text-[11.5px] font-semibold text-sky-900">Nothing was copied. A push would change this:</p>
                    <ul class="mt-1 space-y-0.5 font-mono text-[10.5px] break-all text-sky-800">
                        <li v-for="(line, index) in pushPlan" :key="index">{{ line }}</li>
                    </ul>
                </div>
                <ul class="mt-3 divide-y divide-[#eef1f4] text-[12px]">
                    <li v-for="site in staging.staging" :key="site.id" class="flex items-center justify-between py-2">
                        <a :href="`/websites/${site.id}/advanced`" class="font-mono text-[#1d6f9d] hover:underline">{{ site.domain }}</a>
                        <button type="button" class="text-slate-400 hover:text-rose-600" @click="removeStaging(site.id)"><Icon name="trash" :size="13" /></button>
                    </li>
                </ul>
            </PanelSection>

            <PanelSection title="Mail DNS score" :badge="`${deliverability.grade} · ${deliverability.score}%`">
                <ul class="divide-y divide-[#eef1f4] text-[12px]">
                    <li v-for="check in deliverability.checks" :key="check.name" class="flex items-center justify-between gap-2 py-2">
                        <div>
                            <p class="font-medium text-slate-700">{{ check.name }}</p>
                            <p :class="check.pass ? 'text-emerald-600' : 'text-amber-600'" class="text-[11px]">{{ check.message }}</p>
                        </div>
                        <button v-if="check.action && ['spf', 'dmarc', 'mx', 'dkim'].includes(check.action)" type="button" class="rounded border border-slate-300 bg-white px-2 py-1 text-[11px] text-slate-700" @click="fix(check.action)">Fix</button>
                    </li>
                </ul>
                <p class="mt-2 text-[11px] text-slate-500">{{ deliverability.note }}</p>
            </PanelSection>

            <PanelSection title="Addresses" :badge="addresses.dedicatedIp ?? 'shared IP'">
                <form class="grid gap-2 sm:grid-cols-2" @submit.prevent="saveIps">
                    <FormField label="Dedicated IPv4" :error="ipForm.errors.dedicated_ip">
                        <select v-model="ipForm.dedicated_ip" :class="inputClass">
                            <option value="">Shared address</option>
                            <option v-for="ip in addresses.pool.ipv4" :key="ip" :value="ip">{{ ip }}</option>
                        </select>
                    </FormField>
                    <FormField label="IPv6" :error="ipForm.errors.ipv6">
                        <select v-model="ipForm.ipv6" :class="inputClass">
                            <option value="">None</option>
                            <option v-for="ip in addresses.pool.ipv6" :key="ip" :value="ip">{{ ip }}</option>
                        </select>
                    </FormField>
                    <div class="sm:col-span-2">
                        <button type="submit" :disabled="ipForm.processing" class="rounded border border-slate-300 bg-white px-3 py-1.5 text-[12px] font-medium text-slate-700">Save addresses</button>
                    </div>
                </form>
                <p class="mt-2 text-[11px] text-slate-500">Add addresses to PANEL_IPV4_POOL and PANEL_IPV6_POOL. The web server must listen on them.</p>
            </PanelSection>

            <PanelSection title="Backup targets" :badge="`${backups.targets.length} target`">
                <form class="grid gap-2 sm:grid-cols-2" @submit.prevent="saveTarget">
                    <FormField label="Kind" :error="targetForm.errors.kind">
                        <select v-model="targetForm.kind" :class="inputClass">
                            <option value="s3">S3 bucket</option>
                            <option value="rsync">rsync host</option>
                        </select>
                    </FormField>
                    <template v-if="targetForm.kind === 's3'">
                        <FormField label="Bucket" :error="targetForm.errors.bucket"><input v-model="targetForm.bucket" type="text" :class="inputClass" /></FormField>
                        <FormField label="Region" :error="targetForm.errors.region"><input v-model="targetForm.region" type="text" :class="inputClass" placeholder="eu-central-1" /></FormField>
                    </template>
                    <template v-else>
                        <FormField label="Host" :error="targetForm.errors.host"><input v-model="targetForm.host" type="text" :class="inputClass" placeholder="user@backup.example.com" /></FormField>
                        <FormField label="Path" :error="targetForm.errors.path"><input v-model="targetForm.path" type="text" :class="inputClass" placeholder="/backups" /></FormField>
                    </template>
                    <div class="sm:col-span-2">
                        <button type="submit" :disabled="targetForm.processing" class="rounded border border-slate-300 bg-white px-3 py-1.5 text-[12px] font-medium text-slate-700">Save target</button>
                    </div>
                </form>
                <ul class="mt-3 divide-y divide-[#eef1f4] text-[12px]">
                    <li v-for="target in backups.targets" :key="target.id" class="flex items-center justify-between gap-2 py-2">
                        <span><span class="font-semibold">{{ target.kind }}</span> · <span class="font-mono text-[11px]">{{ target.summary }}</span></span>
                        <button type="button" class="text-slate-400 hover:text-rose-600" @click="removeTarget(target.id)"><Icon name="trash" :size="13" /></button>
                    </li>
                </ul>
                <p v-if="backups.targets.length === 0" class="py-2 text-[12px] text-slate-500">No remote target yet.</p>
            </PanelSection>

            <PanelSection title="Backups and restore">
                <ul class="divide-y divide-[#eef1f4] text-[12px]">
                    <li v-for="backup in backups.rows" :key="backup.id" class="flex flex-wrap items-center justify-between gap-2 py-2">
                        <span><span class="font-mono text-[11px]">{{ backup.filename }}</span> · {{ backup.size }} · {{ backup.at }}</span>
                        <span class="flex gap-1">
                            <button type="button" class="rounded border border-slate-300 bg-white px-2 py-1 text-[11px]" @click="verifyBackup(backup.id)">Check</button>
                            <button type="button" class="rounded border border-slate-300 bg-white px-2 py-1 text-[11px]" @click="restoreNew(backup.id)">Restore as new</button>
                        </span>
                    </li>
                </ul>
                <p v-if="backups.rows.length === 0" class="py-2 text-[12px] text-slate-500">No backup yet.</p>
            </PanelSection>

            <PanelSection title="Files: archive, search and trash">
                <div class="mb-3 flex flex-wrap gap-2">
                    <button type="button" class="rounded border border-slate-300 bg-white px-2.5 py-1.5 text-[11.5px] text-slate-700" @click="compress">Zip files</button>
                    <button type="button" class="rounded border border-slate-300 bg-white px-2.5 py-1.5 text-[11.5px] text-slate-700" @click="extract">Extract zip</button>
                    <button type="button" class="rounded border border-slate-300 bg-white px-2.5 py-1.5 text-[11.5px] text-slate-700" @click="chmod">Set permission</button>
                    <button type="button" class="rounded border border-slate-300 bg-white px-2.5 py-1.5 text-[11.5px] text-slate-700" @click="trash">Move to trash</button>
                </div>
                <form class="flex gap-2" @submit.prevent="runSearch">
                    <input v-model="search" type="text" :class="inputClass" placeholder="Search names and text" />
                    <button type="submit" class="rounded border border-slate-300 bg-white px-3 py-1.5 text-[12px] text-slate-700">Search</button>
                </form>
                <ul v-if="results.length" class="mt-2 max-h-40 divide-y divide-[#eef1f4] overflow-auto text-[11.5px]">
                    <li v-for="result in results" :key="result.path" class="flex justify-between gap-2 py-1.5">
                        <span class="font-mono">{{ result.path }}</span>
                        <span class="text-slate-400">{{ result.match }}</span>
                    </li>
                </ul>
                <div v-if="trash.length" class="mt-3">
                    <p class="mb-1 text-[11.5px] font-semibold text-slate-600">Trash</p>
                    <ul class="divide-y divide-[#eef1f4] text-[11.5px]">
                        <li v-for="name in trash" :key="name" class="flex items-center justify-between gap-2 py-1.5">
                            <span class="font-mono">{{ name }}</span>
                            <button type="button" class="rounded border border-slate-300 bg-white px-2 py-0.5 text-[11px]" @click="restoreTrash(name)">Restore</button>
                        </li>
                    </ul>
                </div>
            </PanelSection>

            <PanelSection title="Alerts" :badge="`${alerts.filter((a) => !a.read).length} unread`">
                <ul class="divide-y divide-[#eef1f4] text-[12px]">
                    <li v-for="alert in alerts" :key="alert.id" class="flex items-start justify-between gap-2 py-2">
                        <span :class="alert.level === 'warning' ? 'text-amber-700' : 'text-slate-700'">{{ alert.message }}</span>
                        <span class="shrink-0 text-[11px] text-slate-400">{{ alert.at }}</span>
                    </li>
                </ul>
                <p v-if="alerts.length === 0" class="py-2 text-[12px] text-slate-500">No alerts.</p>
                <button v-if="alerts.some((a) => !a.read)" type="button" class="mt-2 rounded border border-slate-300 bg-white px-3 py-1.5 text-[11.5px] text-slate-700" @click="readAlerts">Mark all read</button>
            </PanelSection>
        </div>
    </AppLayout>
</template>
