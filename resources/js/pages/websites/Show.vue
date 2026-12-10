<script setup lang="ts">
import { Link, router, useForm } from '@inertiajs/vue3';
import { ref } from 'vue';
import EngineBadge from '@/components/ui/EngineBadge.vue';
import Icon from '@/components/ui/Icon.vue';
import PanelSection from '@/components/ui/PanelSection.vue';
import StatusBadge from '@/components/ui/StatusBadge.vue';
import AppLayout from '@/layouts/AppLayout.vue';
import { index as websitesIndex } from '@/routes/websites';
import type {
    EngineKey,
    SiteLog,
    SslStatus,
    WebsiteBackupRow,
    WebsiteRow,
} from '@/types/panel';

const props = defineProps<{
    website: WebsiteRow;
    engine: EngineKey;
    config: string;
    configPath: string;
    restartCommand: string;
    phpHandler: string;
    ssl: SslStatus;
    logs: SiteLog;
    backups: WebsiteBackupRow[];
    phpVersions: string[];
}>();

const copied = ref<string | null>(null);

async function copy(text: string, key: string): Promise<void> {
    try {
        await navigator.clipboard.writeText(text);
        copied.value = key;
        window.setTimeout(() => {
            copied.value = null;
        }, 2000);
    } catch {
        copied.value = null;
    }
}

const phpForm = useForm({ php_version: props.website.phpVersion });

function changePhp(): void {
    phpForm.post(`/websites/${props.website.id}/php`, {
        preserveScroll: true,
    });
}

function makeBackup(): void {
    router.post(`/websites/${props.website.id}/backups`, {}, { preserveScroll: true });
}

function restoreBackup(backup: WebsiteBackupRow): void {
    if (!window.confirm(`Put ${backup.filename} over the files of ${props.website.domain}?`)) {
        return;
    }

    router.post(`/websites/${props.website.id}/backups/${backup.id}/restore`, {}, { preserveScroll: true });
}

function deleteBackup(backup: WebsiteBackupRow): void {
    if (!window.confirm(`Delete the archive ${backup.filename}?`)) {
        return;
    }

    router.delete(`/websites/${props.website.id}/backups/${backup.id}`, { preserveScroll: true });
}

const features = [
    { label: 'SSL / TLS', enabled: props.website.sslEnabled },
    { label: 'Force HTTPS', enabled: props.website.forceHttps },
    { label: 'Gzip compression', enabled: props.website.gzipEnabled },
    {
        label: 'HTTP/2',
        enabled: props.website.sslEnabled && props.engine !== 'lighttpd',
    },
];

function sslTone(status: string): string {
    return status === 'valid'
        ? 'text-emerald-700'
        : status === 'expiring'
          ? 'text-amber-700'
          : 'text-rose-700';
}
</script>

<template>
    <AppLayout
        :title="website.domain"
        :subtitle="`${website.engineLabel} virtual host · PHP ${website.phpVersion} · port ${website.port}`"
    >
        <template #actions>
            <Link
                :href="`/websites/${website.id}/hosting`"
                class="inline-flex items-center gap-1.5 rounded-xl border border-slate-300 bg-white px-3.5 py-2 text-[13px] font-medium text-slate-700 shadow-sm transition hover:border-slate-400"
            >
                <Icon name="settings" :size="14" />
                Hosting settings
            </Link>
            <Link
                :href="`/websites/${website.id}/tools`"
                class="inline-flex items-center gap-1.5 rounded-xl border border-slate-300 bg-white px-3.5 py-2 text-[13px] font-medium text-slate-700 shadow-sm transition hover:border-slate-400"
            >
                <Icon name="terminal" :size="14" />
                Tools
            </Link>
            <Link
                :href="websitesIndex().url"
                class="inline-flex items-center gap-1.5 rounded-xl border border-slate-300 bg-white px-3.5 py-2 text-[13px] font-medium text-slate-700 shadow-sm transition hover:border-slate-400"
            >
                <Icon name="arrow" :size="14" class="rotate-180" />
                All websites
            </Link>
            <Link
                :href="`${websitesIndex().url}?edit=${website.id}`"
                class="inline-flex items-center gap-1.5 rounded-xl bg-slate-900 px-3.5 py-2 text-[13px] font-medium text-white shadow-sm transition hover:bg-slate-800"
            >
                <Icon name="pencil" :size="14" />
                Edit website
            </Link>
        </template>

        <div class="mb-4 flex flex-wrap items-center gap-2">
            <EngineBadge :engine="website.engine" :label="website.engineLabel" />
            <StatusBadge :status="website.status" :label="website.statusLabel" />
            <span
                class="inline-flex items-center gap-1 rounded-full bg-white px-2.5 py-1 text-[11px] font-medium text-slate-600 ring-1 ring-slate-200 ring-inset"
            >
                <Icon name="lock" :size="12" />
                {{ website.sslEnabled ? 'TLS enabled' : 'No TLS' }}
            </span>
            <a
                :href="`${website.sslEnabled ? 'https' : 'http'}://${website.domain}`"
                target="_blank"
                rel="noreferrer"
                class="inline-flex items-center gap-1 rounded-full bg-white px-2.5 py-1 text-[11px] font-medium text-indigo-600 ring-1 ring-slate-200 ring-inset transition hover:ring-indigo-300"
            >
                <Icon name="external" :size="12" />
                Visit site
            </a>
        </div>

        <div class="grid gap-4 lg:grid-cols-3">
            <section
                class="overflow-hidden rounded-2xl border border-slate-200 bg-white shadow-sm lg:col-span-2"
            >
                <div
                    class="flex flex-wrap items-center justify-between gap-2 border-b border-slate-200 px-5 py-4"
                >
                    <div class="min-w-0">
                        <h2 class="text-sm font-semibold text-slate-900">
                            Generated configuration
                        </h2>
                        <p
                            class="mt-0.5 truncate font-mono text-[11px] text-slate-400"
                            :title="configPath"
                        >
                            {{ configPath }}
                        </p>
                    </div>
                    <button
                        type="button"
                        class="inline-flex items-center gap-1.5 rounded-lg border border-slate-300 px-2.5 py-1.5 text-[12px] font-medium text-slate-600 transition hover:border-slate-400 hover:bg-slate-50"
                        @click="copy(config, 'config')"
                    >
                        <Icon :name="copied === 'config' ? 'check' : 'copy'" :size="13" />
                        {{ copied === 'config' ? 'Copied' : 'Copy config' }}
                    </button>
                </div>
                <pre
                    class="max-h-[560px] overflow-auto bg-[#0b1220] p-5 font-mono text-[11.5px] leading-6 text-slate-200"
                ><code>{{ config }}</code></pre>
            </section>

            <div class="space-y-4">
                <section
                    class="rounded-2xl border border-slate-200 bg-white p-5 shadow-sm"
                >
                    <h2 class="text-sm font-semibold text-slate-900">
                        Site details
                    </h2>
                    <dl class="mt-3 space-y-2.5">
                        <div>
                            <dt class="text-[11px] text-slate-400">
                                Document root
                            </dt>
                            <dd
                                class="mt-0.5 font-mono text-[11.5px] break-all text-slate-700"
                            >
                                {{ website.documentRoot }}
                            </dd>
                        </div>
                        <div class="grid grid-cols-2 gap-3">
                            <div>
                                <dt class="text-[11px] text-slate-400">PHP</dt>
                                <dd class="mt-0.5 text-[12px] text-slate-700">
                                    {{ website.phpVersion }}
                                </dd>
                            </div>
                            <div>
                                <dt class="text-[11px] text-slate-400">Port</dt>
                                <dd class="mt-0.5 text-[12px] text-slate-700">
                                    {{ website.port }}
                                </dd>
                            </div>
                            <div>
                                <dt class="text-[11px] text-slate-400">Owner</dt>
                                <dd class="mt-0.5 text-[12px] text-slate-700">
                                    {{ website.owner ?? 'Unassigned' }}
                                </dd>
                            </div>
                            <div>
                                <dt class="text-[11px] text-slate-400">
                                    Created
                                </dt>
                                <dd class="mt-0.5 text-[12px] text-slate-700">
                                    {{ website.createdAt ?? '—' }}
                                </dd>
                            </div>
                        </div>
                    </dl>

                    <div
                        v-if="website.notes"
                        class="mt-3 rounded-xl bg-slate-50 px-3 py-2 text-[12px] leading-5 text-slate-600"
                    >
                        {{ website.notes }}
                    </div>
                </section>

                <section
                    class="rounded-2xl border border-slate-200 bg-white p-5 shadow-sm"
                >
                    <h2 class="text-sm font-semibold text-slate-900">
                        {{ website.engineLabel }} runtime
                    </h2>
                    <p class="mt-1.5 text-[12px] leading-5 text-slate-500">
                        {{ phpHandler }}
                    </p>

                    <div class="mt-3">
                        <p class="text-[11px] text-slate-400">Apply changes</p>
                        <code
                            class="mt-1 block rounded-lg bg-slate-900 px-2.5 py-2 font-mono text-[11px] break-all text-slate-200"
                        >
                            {{ restartCommand }}
                        </code>
                    </div>
                </section>

                <section
                    class="rounded-2xl border border-slate-200 bg-white p-5 shadow-sm"
                >
                    <h2 class="text-sm font-semibold text-slate-900">
                        SSL certificate
                    </h2>
                    <p class="mt-2 text-[12.5px] font-medium" :class="sslTone(ssl.status)">
                        {{ ssl.label }}
                    </p>
                    <dl class="mt-2 space-y-1.5 text-[12px]">
                        <div class="flex justify-between gap-2">
                            <dt class="text-slate-500">Issuer</dt>
                            <dd class="truncate text-slate-700">{{ ssl.issuer ?? 'Unknown' }}</dd>
                        </div>
                        <div class="flex justify-between gap-2">
                            <dt class="text-slate-500">Expires</dt>
                            <dd class="text-slate-700">{{ ssl.expiresAt ?? '—' }}</dd>
                        </div>
                    </dl>
                    <p class="mt-2 font-mono text-[10.5px] break-all text-slate-400">{{ ssl.path }}</p>
                </section>

                <section
                    class="rounded-2xl border border-slate-200 bg-white p-5 shadow-sm"
                >
                    <h2 class="text-sm font-semibold text-slate-900">
                        PHP version
                    </h2>
                    <p class="mt-1 text-[12px] leading-5 text-slate-500">
                        Change the PHP runtime of this site only. Reload the web server after it.
                    </p>
                    <form class="mt-3 flex items-center gap-2" @submit.prevent="changePhp">
                        <select
                            v-model="phpForm.php_version"
                            class="w-full rounded-lg border border-slate-300 bg-white px-2.5 py-1.5 font-mono text-[12px] text-slate-700"
                        >
                            <option v-for="version in phpVersions" :key="version" :value="version">
                                PHP {{ version }}
                            </option>
                        </select>
                        <button
                            type="submit"
                            :disabled="phpForm.processing || phpForm.php_version === website.phpVersion"
                            class="shrink-0 rounded-lg border border-slate-300 px-2.5 py-1.5 text-[12px] font-medium text-slate-600 transition hover:border-slate-400 hover:bg-slate-50 disabled:opacity-50"
                        >
                            Change
                        </button>
                    </form>
                    <p v-if="phpForm.errors.php_version" class="mt-1.5 text-[11.5px] text-rose-600">
                        {{ phpForm.errors.php_version }}
                    </p>
                </section>

                <section
                    class="rounded-2xl border border-slate-200 bg-white p-5 shadow-sm"
                >
                    <h2 class="text-sm font-semibold text-slate-900">
                        Features
                    </h2>
                    <ul class="mt-3 space-y-2">
                        <li
                            v-for="feature in features"
                            :key="feature.label"
                            class="flex items-center justify-between gap-2 text-[12.5px]"
                        >
                            <span class="text-slate-600">{{ feature.label }}</span>
                            <span
                                class="inline-flex items-center gap-1 text-[11px] font-medium"
                                :class="
                                    feature.enabled
                                        ? 'text-emerald-600'
                                        : 'text-slate-400'
                                "
                            >
                                <Icon
                                    :name="feature.enabled ? 'check' : 'x'"
                                    :size="12"
                                />
                                {{ feature.enabled ? 'On' : 'Off' }}
                            </span>
                        </li>
                    </ul>
                </section>
            </div>
        </div>

        <div class="mt-4 grid gap-4 lg:grid-cols-2">
            <PanelSection title="Backups" :badge="`${backups.length} archives`">
                <div class="mb-3 flex flex-wrap items-center justify-between gap-2">
                    <p class="text-[12px] text-slate-600">
                        A backup is a zip of the site folder, kept under storage, not in the folder it copies.
                    </p>
                    <button
                        type="button"
                        class="inline-flex items-center gap-1.5 rounded border border-[#1d6f9d] bg-gradient-to-b from-[#3d9ccd] to-[#2a87ba] px-3 py-1.5 text-[12px] font-semibold text-white shadow-sm transition hover:from-[#46a6d7] hover:to-[#2f91c5]"
                        @click="makeBackup"
                    >
                        <Icon name="backup" :size="14" />
                        Back up now
                    </button>
                </div>

                <div v-if="backups.length > 0" class="overflow-x-auto">
                    <table class="w-full text-left text-[12.5px]">
                        <thead class="border-b border-[#e0e6ec] bg-[#f7f9fb] text-[11px] tracking-wide text-slate-500 uppercase">
                            <tr>
                                <th class="py-2 pr-3 font-semibold">Archive</th>
                                <th class="px-3 py-2 font-semibold">Size</th>
                                <th class="px-3 py-2 font-semibold">Written</th>
                                <th class="py-2 pl-3 text-right font-semibold">Actions</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-[#eef1f4]">
                            <tr v-for="backup in backups" :key="backup.id">
                                <td class="py-2 pr-3 font-mono text-[11.5px] text-slate-700">{{ backup.filename }}</td>
                                <td class="px-3 py-2 text-slate-600">{{ backup.size }}</td>
                                <td class="px-3 py-2 text-slate-500">{{ backup.createdAt }}</td>
                                <td class="py-2 pl-3">
                                    <div class="flex items-center justify-end gap-1">
                                        <a
                                            :href="`/websites/${website.id}/backups/${backup.id}/download`"
                                            class="rounded p-1.5 text-slate-400 transition hover:bg-slate-100 hover:text-slate-700"
                                            title="Download the archive"
                                        >
                                            <Icon name="backup" :size="14" />
                                        </a>
                                        <button
                                            type="button"
                                            class="rounded p-1.5 text-slate-400 transition hover:bg-amber-50 hover:text-amber-700"
                                            title="Restore over the current files"
                                            @click="restoreBackup(backup)"
                                        >
                                            <Icon name="transfer" :size="14" />
                                        </button>
                                        <button
                                            type="button"
                                            class="rounded p-1.5 text-slate-400 transition hover:bg-rose-50 hover:text-rose-600"
                                            title="Delete the archive"
                                            @click="deleteBackup(backup)"
                                        >
                                            <Icon name="trash" :size="14" />
                                        </button>
                                    </div>
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>
                <p v-else class="py-3 text-[12px] text-slate-500">
                    No backup yet. The panel reads the site folder on this machine.
                </p>
            </PanelSection>

            <PanelSection title="Site log" :badge="logs.available ? 'live file' : 'no file'">
                <div class="mb-2 flex flex-wrap items-center justify-between gap-2">
                    <p class="font-mono text-[11px] break-all text-slate-400">
                        {{ logs.path ?? `${logs.directory}/${website.domain}.error.log` }}
                    </p>
                    <div class="flex items-center gap-1.5">
                        <button
                            v-if="logs.available"
                            type="button"
                            class="rounded border border-slate-300 px-2 py-1 text-[11.5px] font-medium text-slate-600 transition hover:bg-slate-50"
                            @click="copy(logs.lines.join('\n'), 'log')"
                        >
                            {{ copied === 'log' ? 'Copied' : 'Copy' }}
                        </button>
                        <button
                            type="button"
                            class="rounded border border-slate-300 px-2 py-1 text-[11.5px] font-medium text-slate-600 transition hover:bg-slate-50"
                            @click="router.reload()"
                        >
                            Refresh
                        </button>
                    </div>
                </div>

                <pre
                    v-if="logs.available"
                    class="max-h-[320px] overflow-auto rounded bg-[#0b1220] p-3 font-mono text-[11px] leading-5 text-slate-200"
                ><code>{{ logs.lines.join('\n') }}</code></pre>
                <p v-else class="rounded border border-dashed border-slate-300 px-3 py-4 text-[12px] text-slate-500">
                    No readable log file for this site on this machine. The panel looks in
                    <span class="font-mono text-[11px]">{{ logs.directory }}</span>
                    and in
                    <span class="font-mono text-[11px]">storage/logs/sites/{{ website.domain }}.log</span>.
                </p>
            </PanelSection>
        </div>
    </AppLayout>
</template>
