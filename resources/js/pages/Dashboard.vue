<script setup lang="ts">
import { Link } from '@inertiajs/vue3';
import { computed } from 'vue';
import EngineBadge from '@/components/ui/EngineBadge.vue';
import NavTile from '@/components/ui/NavTile.vue';
import PanelSection from '@/components/ui/PanelSection.vue';
import StatusBadge from '@/components/ui/StatusBadge.vue';
import UsageMeter from '@/components/ui/UsageMeter.vue';
import AppLayout from '@/layouts/AppLayout.vue';
import { formatMegabytes } from '@/lib/format';
import { services as servicesRoute } from '@/routes';
import { index as installerIndex } from '@/routes/installer';
import { index as databasesIndex } from '@/routes/databases';
import { index as ftpIndex } from '@/routes/ftp';
import { index as mailIndex } from '@/routes/mail';
import { index as websitesIndex, show as showWebsite } from '@/routes/websites';
import type {
    AccountInfo,
    AdminSummary,
    DomainOption,
    EngineKey,
    InstalledStack,
    LimitSummary,
    RecentActionRow,
    RuntimeInfo,
    ServiceSummary,
    StatusKey,
    UsageStat,
} from '@/types/panel';

interface RecentWebsite {
    id: number;
    domain: string;
    engine: EngineKey;
    engineLabel: string;
    phpVersion: string;
    status: StatusKey;
    statusLabel: string;
    createdAt: string | null;
}

const props = defineProps<{
    audience: 'admin' | 'user';
    limits: Record<string, LimitSummary>;
    administration: AdminSummary | null;
    stats: {
        websites: number;
        databases: number;
        mailboxes: number;
        ftpAccounts: number;
    };
    usage: {
        disk: UsageStat;
        bandwidth: UsageStat;
        emails: UsageStat;
        ftp: UsageStat;
        databases: UsageStat;
        inodes: UsageStat;
    };
    account: AccountInfo;
    domains: DomainOption[];
    recentWebsites: RecentWebsite[];
    recentActivity: RecentActionRow[];
    services: ServiceSummary;
    stack: InstalledStack;
    runtime: RuntimeInfo;
}>();

type Tone = 'blue' | 'teal' | 'indigo' | 'amber' | 'green' | 'rose' | 'slate';

interface Tile {
    label: string;
    icon: string;
    href: string;
    tone: Tone;
}

function percent(stat: UsageStat): number {
    if (stat.limit <= 0) {
        return 0;
    }

    return (stat.used / stat.limit) * 100;
}

function megabytes(stat: UsageStat): string {
    return `${formatMegabytes(stat.used)} / ${formatMegabytes(stat.limit)}`;
}

function count(stat: UsageStat): string {
    return `${stat.used} / ${stat.limit}`;
}

const websitesUrl = websitesIndex().url;
const databasesUrl = databasesIndex().url;
const mailUrl = mailIndex().url;
const ftpUrl = ftpIndex().url;
const servicesUrl = servicesRoute().url;
const installerUrl = installerIndex().url;

const accountTiles: Tile[] = [
    { label: 'Domain Setup', icon: 'globe', href: websitesUrl, tone: 'blue' },
    {
        label: 'Subdomain Management',
        icon: 'layers',
        href: `${websitesUrl}?create=1`,
        tone: 'teal',
    },
    {
        label: 'SSL Certificates',
        icon: 'shield',
        href: websitesUrl,
        tone: 'green',
    },
    { label: 'FTP Management', icon: 'folder', href: ftpUrl, tone: 'amber' },
    {
        label: 'MySQL Management',
        icon: 'database',
        href: databasesUrl,
        tone: 'indigo',
    },
    { label: 'Site Redirection', icon: 'redirect', href: websitesUrl, tone: 'rose' },
    {
        label: 'Server Stack',
        icon: 'server',
        href: installerUrl,
        tone: 'slate',
    },
];

const mailTiles: Tile[] = [
    { label: 'E-mail Accounts', icon: 'mail', href: mailUrl, tone: 'blue' },
    { label: 'Forwarders', icon: 'reply', href: mailUrl, tone: 'teal' },
    { label: 'Mailbox Quotas', icon: 'hdd', href: mailUrl, tone: 'amber' },
    { label: 'SMTP / IMAP / POP3', icon: 'server', href: mailUrl, tone: 'indigo' },
    { label: 'MX Records', icon: 'transfer', href: mailUrl, tone: 'green' },
    { label: 'Spam Filters', icon: 'filter', href: mailUrl, tone: 'rose' },
];

const adminTiles: Tile[] = [
    { label: 'Accounts', icon: 'users', href: '/admin/users', tone: 'indigo' },
    { label: 'Activity log', icon: 'clock', href: '/admin/activity', tone: 'slate' },
    { label: 'Server stack', icon: 'server', href: installerUrl, tone: 'blue' },
];

const advancedTiles: Tile[] = [
    {
        label: 'Nginx Proxy Rules',
        icon: 'redirect',
        href: servicesUrl,
        tone: 'blue',
    },
    {
        label: '.htaccess Support',
        icon: 'file',
        href: websitesUrl,
        tone: 'teal',
    },
    {
        label: 'PHP Handlers',
        icon: 'terminal',
        href: servicesUrl,
        tone: 'indigo',
    },
    {
        label: 'SSL & HTTPS',
        icon: 'lock',
        href: websitesUrl,
        tone: 'green',
    },
    {
        label: 'Database Engines',
        icon: 'database',
        href: databasesUrl,
        tone: 'amber',
    },
    {
        label: 'Transfer Protocols',
        icon: 'key',
        href: ftpUrl,
        tone: 'slate',
    },
];

const meters = computed(() => [
    {
        label: 'Disk Space',
        value: megabytes(props.usage.disk),
        percent: percent(props.usage.disk),
    },
    {
        label: 'Bandwidth',
        value: megabytes(props.usage.bandwidth),
        percent: percent(props.usage.bandwidth),
    },
    {
        label: 'E-mails',
        value: count(props.usage.emails),
        percent: percent(props.usage.emails),
    },
    {
        label: 'FTP Accounts',
        value: count(props.usage.ftp),
        percent: percent(props.usage.ftp),
    },
    {
        label: 'Databases',
        value: count(props.usage.databases),
        percent: percent(props.usage.databases),
    },
    {
        label: 'Inode',
        value: String(props.usage.inodes.used),
        percent: percent(props.usage.inodes),
    },
]);
</script>

<template>
    <AppLayout
        title="Dashboard"
        :subtitle="`${stack.label} stack on ${runtime.host} · ${stack.engineLabel} · PHP ${stack.phpVersions.join(', ')}`"
    >
        <template #actions>
            <Link
                :href="`${websitesUrl}?create=1`"
                class="inline-flex items-center gap-1.5 rounded border border-[#1d6f9d] bg-gradient-to-b from-[#3d9ccd] to-[#2a87ba] px-3 py-1.5 text-[12px] font-semibold text-white shadow-sm transition hover:from-[#46a6d7] hover:to-[#2f91c5]"
            >
                New website
            </Link>
            <Link
                :href="installerUrl"
                class="inline-flex items-center gap-1.5 rounded border border-[#c2ccd5] bg-white px-3 py-1.5 text-[12px] font-semibold text-slate-700 shadow-sm transition hover:border-[#9fb1c0] hover:text-[#156c9b]"
            >
                Software
            </Link>
            <Link
                :href="servicesUrl"
                class="inline-flex items-center gap-1.5 rounded border border-[#c2ccd5] bg-white px-3 py-1.5 text-[12px] font-semibold text-slate-700 shadow-sm transition hover:border-[#9fb1c0] hover:text-[#156c9b]"
            >
                Services
            </Link>
        </template>

        <div class="grid items-start gap-4 xl:grid-cols-[minmax(0,1fr)_368px]">
            <div class="space-y-4">
                <PanelSection title="Account Manager">
                    <div
                        class="grid grid-cols-3 gap-x-1 gap-y-3 sm:grid-cols-4 lg:grid-cols-7"
                    >
                        <NavTile
                            v-for="tile in accountTiles"
                            :key="tile.label"
                            :label="tile.label"
                            :icon="tile.icon"
                            :href="tile.href"
                            :tone="tile.tone"
                        />
                    </div>
                </PanelSection>

                <PanelSection v-if="stack.available.mail" title="E-Mail Manager">
                    <div
                        class="grid grid-cols-3 gap-x-1 gap-y-3 sm:grid-cols-4 lg:grid-cols-6"
                    >
                        <NavTile
                            v-for="tile in mailTiles"
                            :key="tile.label"
                            :label="tile.label"
                            :icon="tile.icon"
                            :href="tile.href"
                            :tone="tile.tone"
                        />
                    </div>
                </PanelSection>

                <PanelSection
                    title="Advanced Features"
                    :badge="`${services.installed}/${services.total} services`"
                >
                    <div
                        class="grid grid-cols-3 gap-x-1 gap-y-3 sm:grid-cols-4 lg:grid-cols-6"
                    >
                        <NavTile
                            v-for="tile in advancedTiles"
                            :key="tile.label"
                            :label="tile.label"
                            :icon="tile.icon"
                            :href="tile.href"
                            :tone="tile.tone"
                        />
                    </div>
                </PanelSection>

                <PanelSection
                    v-if="audience === 'admin' && administration"
                    title="Administration"
                    :badge="`${administration.users} accounts`"
                >
                    <div class="mb-3 grid grid-cols-2 gap-2 sm:grid-cols-4">
                        <div class="rounded border border-[#e0e6ec] bg-[#fbfcfd] px-3 py-2">
                            <p class="text-[10.5px] tracking-wide text-slate-500 uppercase">Accounts</p>
                            <p class="text-[16px] font-semibold text-[#1d3d52]">{{ administration.users }}</p>
                        </div>
                        <div class="rounded border border-[#e0e6ec] bg-[#fbfcfd] px-3 py-2">
                            <p class="text-[10.5px] tracking-wide text-slate-500 uppercase">Admins</p>
                            <p class="text-[16px] font-semibold text-[#1d3d52]">{{ administration.admins }}</p>
                        </div>
                        <div class="rounded border border-[#e0e6ec] bg-[#fbfcfd] px-3 py-2">
                            <p class="text-[10.5px] tracking-wide text-slate-500 uppercase">Suspended</p>
                            <p class="text-[16px] font-semibold text-[#1d3d52]">{{ administration.suspended }}</p>
                        </div>
                        <div class="rounded border border-[#e0e6ec] bg-[#fbfcfd] px-3 py-2">
                            <p class="text-[10.5px] tracking-wide text-slate-500 uppercase">Installs</p>
                            <p class="text-[16px] font-semibold text-[#1d3d52]">{{ administration.installs }}</p>
                        </div>
                    </div>
                    <div class="grid grid-cols-3 gap-x-1 gap-y-3 sm:grid-cols-4 lg:grid-cols-6">
                        <NavTile
                            v-for="tile in adminTiles"
                            :key="tile.label"
                            :label="tile.label"
                            :icon="tile.icon"
                            :href="tile.href"
                            :tone="tile.tone"
                        />
                    </div>
                </PanelSection>

                <PanelSection
                    title="Recently created websites"
                    :badge="`${stats.websites} total`"
                >
                    <div
                        v-if="recentWebsites.length > 0"
                        class="-mx-4 -my-4 overflow-x-auto"
                    >
                        <table class="w-full text-left text-[12.5px]">
                            <thead
                                class="border-b border-[#e0e6ec] bg-[#f7f9fb] text-[11px] tracking-wide text-slate-500 uppercase"
                            >
                                <tr>
                                    <th class="px-4 py-2 font-semibold">Domain</th>
                                    <th class="px-3 py-2 font-semibold">Engine</th>
                                    <th class="px-3 py-2 font-semibold">PHP</th>
                                    <th class="px-3 py-2 font-semibold">Status</th>
                                    <th class="px-4 py-2 text-right font-semibold">
                                        Created
                                    </th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-[#eef1f4]">
                                <tr
                                    v-for="site in recentWebsites"
                                    :key="site.id"
                                    class="transition hover:bg-[#f5f9fc]"
                                >
                                    <td class="px-4 py-2.5">
                                        <Link
                                            :href="showWebsite(site.id).url"
                                            class="font-medium text-[#156c9b] hover:underline"
                                        >
                                            {{ site.domain }}
                                        </Link>
                                    </td>
                                    <td class="px-3 py-2.5">
                                        <EngineBadge
                                            :engine="site.engine"
                                            :label="site.engineLabel"
                                        />
                                    </td>
                                    <td
                                        class="px-3 py-2.5 font-mono text-[11.5px] text-slate-600"
                                    >
                                        {{ site.phpVersion }}
                                    </td>
                                    <td class="px-3 py-2.5">
                                        <StatusBadge
                                            :status="site.status"
                                            :label="site.statusLabel"
                                        />
                                    </td>
                                    <td
                                        class="px-4 py-2.5 text-right text-[11.5px] text-slate-400"
                                    >
                                        {{ site.createdAt }}
                                    </td>
                                </tr>
                            </tbody>
                        </table>
                    </div>

                    <div
                        v-else
                        class="flex flex-col items-center gap-2 py-6 text-center"
                    >
                        <p class="text-[13px] font-medium text-slate-700">
                            No websites yet
                        </p>
                        <p class="text-[12px] text-slate-500">
                            Add your first domain and choose a web server engine.
                        </p>
                        <Link
                            :href="`${websitesUrl}?create=1`"
                            class="mt-1 rounded border border-[#1d6f9d] bg-gradient-to-b from-[#3d9ccd] to-[#2a87ba] px-3 py-1.5 text-[12px] font-semibold text-white"
                        >
                            Create website
                        </Link>
                    </div>
                </PanelSection>
                <PanelSection
                    title="Your recent changes"
                    :badge="`${recentActivity.length} entries`"
                >
                    <ul v-if="recentActivity.length > 0" class="divide-y divide-[#eef1f4] text-[12.5px]">
                        <li
                            v-for="entry in recentActivity"
                            :key="entry.id"
                            class="flex flex-wrap items-center justify-between gap-2 py-2 first:pt-0 last:pb-0"
                        >
                            <span class="text-slate-700">{{ entry.description }}</span>
                            <span class="font-mono text-[11px] text-slate-400">
                                {{ entry.action }} · {{ entry.timeAgo }}
                            </span>
                        </li>
                    </ul>
                    <p v-else class="py-2 text-[12px] text-slate-500">
                        Nothing yet. Your changes appear here as you use the panel.
                    </p>
                    <Link
                        href="/account"
                        class="mt-2 inline-block text-[12px] font-medium text-[#1b7fb8] hover:underline"
                    >
                        See every change on your account
                    </Link>
                </PanelSection>
            </div>

            <aside class="space-y-4">
                <PanelSection title="Your Account" collapsible>
                    <p class="text-[13px] text-slate-600">
                        Usage, logs and statistics
                    </p>
                    <Link
                        :href="servicesUrl"
                        class="mt-1 inline-flex items-center gap-1 text-[12px] text-[#1b7fb8] hover:underline"
                    >
                        <span aria-hidden="true">•</span>
                        View more
                    </Link>

                    <div
                        class="mt-3 space-y-3.5 rounded border border-[#d8e0e7] bg-[#fbfcfd] p-3.5"
                    >
                        <UsageMeter
                            v-for="meter in meters"
                            :key="meter.label"
                            :label="meter.label"
                            :value="meter.value"
                            :percent="meter.percent"
                        />
                    </div>

                    <div class="mt-4 grid grid-cols-[1fr_auto] gap-x-3 gap-y-2.5 text-[12px]">
                        <dl class="col-span-2 grid grid-cols-[88px_1fr] gap-x-2 gap-y-2.5">
                            <dt class="text-slate-500">Name</dt>
                            <dd class="truncate font-medium text-slate-800">{{ account.name }}</dd>
                            <dt class="text-slate-500">E-mail</dt>
                            <dd class="truncate text-slate-700">{{ account.email }}</dd>
                            <dt class="text-slate-500">Role</dt>
                            <dd class="truncate text-slate-700">{{ account.roleLabel }}</dd>
                            <dt class="text-slate-500">Domain</dt>
                            <dd class="truncate font-medium text-slate-800">
                                {{ account.domain ?? 'No domain yet' }}
                            </dd>
                            <dt class="text-slate-500">Last time login</dt>
                            <dd class="truncate text-slate-700">
                                {{ account.lastLogin ?? 'Not tracked yet' }}
                            </dd>
                            <dt class="text-slate-500">Active Since</dt>
                            <dd class="truncate text-slate-700">
                                {{ account.activeSince ?? '—' }}
                            </dd>
                        </dl>
                        <div
                            class="col-span-2 flex flex-wrap items-center justify-end gap-x-4 gap-y-1 border-t border-[#eef1f4] pt-2.5 text-[12px] font-medium text-[#1b7fb8]"
                        >
                            <Link href="/account" class="hover:underline">
                                • Your account
                            </Link>
                            <Link :href="websitesUrl" class="hover:underline">
                                • View Configuration
                            </Link>
                            <Link :href="servicesUrl" class="hover:underline">
                                • Server Info
                            </Link>
                        </div>
                    </div>
                </PanelSection>

                <PanelSection title="Domain Setup" collapsible>
                    <ul
                        v-if="domains.length > 0"
                        class="divide-y divide-[#eef1f4] text-[12.5px]"
                    >
                        <li
                            v-for="domain in domains.slice(0, 6)"
                            :key="domain.id"
                            class="flex items-center justify-between gap-2 py-2 first:pt-0 last:pb-0"
                        >
                            <Link
                                :href="showWebsite(domain.id).url"
                                class="truncate font-medium text-[#156c9b] hover:underline"
                            >
                                {{ domain.domain }}
                            </Link>
                            <span class="shrink-0 text-[11px] text-slate-400">
                                Active
                            </span>
                        </li>
                    </ul>
                    <p v-else class="text-[12px] text-slate-500">
                        No domains configured on this server yet.
                    </p>

                    <Link
                        :href="`${websitesUrl}?create=1`"
                        class="mt-3 inline-flex items-center gap-1.5 rounded border border-[#c2ccd5] bg-white px-2.5 py-1.5 text-[12px] font-semibold text-slate-700 transition hover:border-[#9fb1c0] hover:text-[#156c9b]"
                    >
                        Add a domain
                    </Link>
                </PanelSection>

                <PanelSection title="Server" collapsible>
                    <dl class="space-y-2 text-[12px]">
                        <div class="flex items-center justify-between gap-2">
                            <dt class="text-slate-500">Stack</dt>
                            <dd class="truncate font-mono text-[11.5px] text-slate-700">
                                {{ stack.label }} · {{ stack.methodLabel }}
                            </dd>
                        </div>
                        <div class="flex items-center justify-between gap-2">
                            <dt class="text-slate-500">Web server</dt>
                            <dd class="truncate font-mono text-[11.5px] text-slate-700">
                                {{ stack.engineLabel }}
                            </dd>
                        </div>
                        <div class="flex items-center justify-between gap-2">
                            <dt class="text-slate-500">PHP</dt>
                            <dd class="truncate font-mono text-[11.5px] text-slate-700">
                                {{ stack.phpVersions.join(', ') }}
                            </dd>
                        </div>
                        <div class="flex items-center justify-between gap-2">
                            <dt class="text-slate-500">Host</dt>
                            <dd class="truncate font-mono text-[11.5px] text-slate-700">
                                {{ runtime.host }}
                            </dd>
                        </div>
                        <div class="flex items-center justify-between gap-2">
                            <dt class="text-slate-500">Laravel</dt>
                            <dd class="font-mono text-[11.5px] text-slate-700">
                                {{ runtime.laravel }}
                            </dd>
                        </div>
                        <div class="flex items-center justify-between gap-2">
                            <dt class="text-slate-500">Platform</dt>
                            <dd class="font-mono text-[11.5px] text-slate-700">
                                {{ runtime.os }}
                            </dd>
                        </div>
                        <div class="flex items-center justify-between gap-2">
                            <dt class="text-slate-500">Services detected</dt>
                            <dd class="font-mono text-[11.5px] text-slate-700">
                                {{ services.installed }} / {{ services.total }}
                            </dd>
                        </div>
                    </dl>
                </PanelSection>
            </aside>
        </div>
    </AppLayout>
</template>
