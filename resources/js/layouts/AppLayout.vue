<script setup lang="ts">
import { Head, Link, router, usePage } from '@inertiajs/vue3';
import { computed, ref, watch } from 'vue';
import Icon from '@/components/ui/Icon.vue';
import { dashboard, services } from '@/routes';
import { index as installerIndex } from '@/routes/installer';
import { index as databasesIndex } from '@/routes/databases';
import { index as ftpIndex } from '@/routes/ftp';
import { index as mailIndex } from '@/routes/mail';
import { index as websitesIndex, show as showWebsite } from '@/routes/websites';
import type { DomainOption, FlashProps, InstalledStack } from '@/types/panel';

defineProps<{
    title: string;
    subtitle?: string;
}>();

interface SharedProps {
    flash?: FlashProps;
    alertCount?: number;
    panel?: { version: string; host: string };
    stack?: InstalledStack;
    domains?: DomainOption[];
    auth?: { user: { name: string; email: string; role: 'admin' | 'reseller' | 'user' } | null };
    impersonating?: string | null;
    hostApply?: { enabled: boolean; lastRunAt: string | null; stale: boolean; pending: number };
    [key: string]: unknown;
}

interface NavItem {
    name: string;
    href: string;
    icon: string;
}

interface NavGroup {
    label: string;
    items: NavItem[];
}

const page = usePage<SharedProps>();

const stack = computed<InstalledStack | null>(() => page.props.stack ?? null);

const navGroups = computed<NavGroup[]>(() => {
    const installed = stack.value?.installed === true;
    const available = stack.value?.available ?? {};
    const role = page.props.auth?.user?.role;

    if (!installed) {
        return [
            {
                label: 'Setup',
                items: [{ name: 'Software', href: installerIndex().url, icon: 'bolt' }],
            },
        ];
    }

    const hosting: NavItem[] = [
        { name: 'Dashboard', href: dashboard().url, icon: 'grid' },
        { name: 'Websites', href: websitesIndex().url, icon: 'globe' },
    ];

    if (available.database) {
        hosting.push({ name: 'Databases', href: databasesIndex().url, icon: 'database' });
    }

    if (available.mail) {
        hosting.push({ name: 'E-Mail', href: mailIndex().url, icon: 'mail' });
    }

    if (available.ftp) {
        hosting.push({ name: 'FTP / SFTP', href: ftpIndex().url, icon: 'folder' });
    }

    hosting.push({ name: 'Services', href: services().url, icon: 'server' });

    const groups: NavGroup[] = [{ label: 'Web hosting', items: hosting }];

    if (role === 'reseller') {
        groups.push({
            label: 'Reseller',
            items: [
                { name: 'Clients', href: '/reseller/clients', icon: 'users' },
                { name: 'Plans', href: '/reseller/plans', icon: 'layers' },
                { name: 'Reseller settings', href: '/reseller/settings', icon: 'settings' },
            ],
        });
    }

    if (role === 'admin') {
        groups.push(
            {
                label: 'Server admin',
                items: [
                    { name: 'Accounts', href: '/admin/users', icon: 'users' },
                    { name: 'Plans', href: '/admin/plans', icon: 'layers' },
                    { name: 'Servers', href: '/admin/servers', icon: 'server' },
                    { name: 'Provisioning', href: '/admin/provision', icon: 'layers' },
                    { name: 'Health', href: '/admin/health', icon: 'server' },
                    { name: 'Security', href: '/admin/security', icon: 'shield' },
                    { name: 'Import', href: '/admin/import', icon: 'upload' },
                    { name: 'Transfers', href: '/admin/transfers', icon: 'arrow' },
                    { name: 'WordPress', href: '/admin/wordpress', icon: 'globe' },
                    { name: 'Activity', href: '/admin/activity', icon: 'clock' },
                ],
            },
            {
                label: 'System',
                items: [
                    { name: 'Host steps', href: '/admin/commands', icon: 'terminal' },
                    { name: 'Host tasks', href: '/admin/host-tasks', icon: 'play' },
                    { name: 'API log', href: '/admin/api-log', icon: 'key' },
                    { name: 'API docs', href: '/admin/openapi', icon: 'book' },
                ],
            },
        );
    }

    groups.push({
        label: 'Setup',
        items: [{ name: 'Software', href: installerIndex().url, icon: 'bolt' }],
    });

    return groups;
});

const navigation = computed<NavItem[]>(() => navGroups.value.flatMap((group) => group.items));

const currentPath = computed(() => page.url.split('?')[0]);

function isActive(href: string): boolean {
    return href === '/'
        ? currentPath.value === '/'
        : currentPath.value === href || currentPath.value.startsWith(`${href}/`);
}

const panelHost = computed(() => page.props.panel?.host ?? 'localhost');
const panelVersion = computed(() => page.props.panel?.version ?? '1.0.0');
const domains = computed<DomainOption[]>(() => page.props.domains ?? []);
const userName = computed(() => page.props.auth?.user?.name ?? 'admin');
const userEmail = computed(() => page.props.auth?.user?.email ?? '');
const userRole = computed(() => {
    const role = page.props.auth?.user?.role;

    if (role === 'admin') {
        return 'Administrator';
    }

    return role === 'reseller' ? 'Reseller' : 'Account';
});
const menuOpen = ref(false);
const navOpen = ref(false);

function signOut(): void {
    router.post('/logout');
}

const impersonator = computed(() => page.props.impersonating ?? null);
const alertCount = computed(() => page.props.alertCount ?? 0);
const hostApply = computed(() => page.props.hostApply ?? null);
const isAdmin = computed(() => page.props.auth?.user?.role === 'admin');

function stopImpersonating(): void {
    router.post('/impersonate/stop');
}

const selectedDomain = computed({
    get: (): string => {
        const match = currentPath.value.match(/^\/websites\/(\d+)$/);

        return match ? match[1] : '';
    },
    set: (value: string): void => {
        if (value) {
            router.visit(showWebsite(Number(value)).url);
        }
    },
});

const search = ref('');

const searchMatches = computed<NavItem[]>(() => {
    const term = search.value.trim().toLowerCase();

    if (term.length === 0) {
        return [];
    }

    return navigation.value.filter((item) =>
        item.name.toLowerCase().includes(term),
    );
});

type ToastTone = 'success' | 'secret' | 'error' | 'info';

interface Toast {
    id: number;
    tone: ToastTone;
    message: string;
}

const toasts = ref<Toast[]>([]);
let nextToastId = 1;

function pushToast(tone: ToastTone, message: string): void {
    const id = nextToastId++;
    toasts.value.push({ id, tone, message });
    window.setTimeout(() => {
        toasts.value = toasts.value.filter((toast) => toast.id !== id);
    }, 9000);
}

watch(
    () => page.props.flash,
    (flash) => {
        if (!flash) {
            return;
        }

        if (flash.success) {
            pushToast('success', flash.success);
        }

        if (flash.secret) {
            pushToast('secret', `Temporary password: ${flash.secret}`);
        }

        if (flash.info) {
            pushToast('info', flash.info);
        }

        if (flash.error) {
            pushToast('error', flash.error);
        }
    },
    { immediate: true },
);

watch(
    () => page.url,
    () => {
        navOpen.value = false;
    },
);
</script>

<template>
    <Head :title="title" />

    <div class="min-h-screen bg-[#eef1f4] text-slate-800">
        <div
            v-if="impersonator"
            class="flex flex-wrap items-center justify-center gap-2 bg-amber-500 px-3 py-1.5 text-[12px] font-medium text-amber-950"
        >
            <Icon name="alert" :size="14" />
            <span>You are signed in as {{ userName }}. Your own account is {{ impersonator }}.</span>
            <button
                type="button"
                class="rounded border border-amber-900/30 bg-amber-100 px-2 py-0.5 text-[11.5px] font-semibold text-amber-900 transition hover:bg-amber-50"
                @click="stopImpersonating"
            >
                Return to my account
            </button>
        </div>
        <div
            v-if="hostApply && !hostApply.enabled && hostApply.pending > 0"
            class="flex flex-wrap items-center justify-center gap-2 bg-rose-600 px-3 py-1.5 text-[12px] font-medium text-white"
        >
            <Icon name="alert" :size="14" />
            <span>
                {{ hostApply.pending }} server step(s) wait. Host changes are off, so the panel did
                not apply them.
                <span v-if="isAdmin">
                    Set <code class="font-mono">PANEL_APPLY_TO_HOST=true</code> and run
                    <code class="font-mono">php artisan panel:host-run</code>.
                </span>
            </span>
        </div>
        <div
            v-else-if="hostApply?.enabled && hostApply.stale && isAdmin"
            class="flex flex-wrap items-center justify-center gap-2 bg-amber-500 px-3 py-1.5 text-[12px] font-medium text-amber-950"
        >
            <Icon name="alert" :size="14" />
            <span>
                No server step ran for a day or more ({{ hostApply.lastRunAt ?? 'never' }}). Check
                that the scheduler and the worker run.
            </span>
        </div>

        <header class="sticky top-0 z-40">
            <div
                class="bg-gradient-to-b from-[#2389c2] to-[#156c9b] shadow-[0_2px_6px_rgba(10,40,60,0.25)]"
            >
                <div class="flex h-[62px] items-center gap-3 px-3 sm:px-5">
                    <button
                        type="button"
                        class="flex h-9 w-9 shrink-0 items-center justify-center rounded text-white transition hover:bg-white/15 lg:hidden"
                        aria-label="Open menu"
                        :aria-expanded="navOpen"
                        @click="navOpen = true"
                    >
                        <svg viewBox="0 0 24 24" class="h-5 w-5" aria-hidden="true">
                            <path
                                d="M4 7h16M4 12h16M4 17h16"
                                fill="none"
                                stroke="currentColor"
                                stroke-width="2"
                                stroke-linecap="round"
                            />
                        </svg>
                    </button>

                    <Link
                        :href="dashboard().url"
                        class="flex shrink-0 items-center gap-2.5"
                        aria-label="FreeNetly dashboard"
                    >
                        <svg viewBox="0 0 44 44" class="h-9 w-9" aria-hidden="true">
                            <g
                                fill="none"
                                stroke="#ffffff"
                                stroke-width="3.4"
                                stroke-linecap="round"
                                stroke-linejoin="round"
                                opacity="0.92"
                            >
                                <path d="M9 18.5l13-9 13 9" />
                                <path d="M9 27l13 9 13-9" />
                            </g>
                            <path
                                d="M9 22.75l13-9 13 9"
                                fill="none"
                                stroke="#a6e2fa"
                                stroke-width="3.4"
                                stroke-linecap="round"
                                stroke-linejoin="round"
                            />
                        </svg>
                        <span class="hidden leading-none sm:block">
                            <span
                                class="block text-[19px] font-bold tracking-tight text-white drop-shadow-[0_1px_1px_rgba(0,0,0,0.2)]"
                            >
                                FreeNetly
                            </span>
                            <span
                                class="mt-1 block text-[10px] font-medium tracking-[0.09em] text-[#c4e9fb] uppercase"
                            >
                                web control panel
                            </span>
                        </span>
                    </Link>

                    <div class="relative hidden min-w-0 flex-1 md:block">
                        <div
                            class="flex items-center gap-2 rounded-full bg-white px-3.5 py-1.5 shadow-[inset_0_1px_2px_rgba(15,40,60,0.15)]"
                        >
                            <Icon name="search" :size="15" class="text-[#7b93a5]" />
                            <input
                                v-model="search"
                                type="search"
                                placeholder="Please enter your search criteria"
                                aria-label="Search panel sections"
                                class="w-full bg-transparent text-[12.5px] text-slate-700 placeholder:text-slate-400 focus:outline-none"
                                @keydown.escape="search = ''"
                            />
                        </div>
                        <div
                            v-if="searchMatches.length > 0"
                            class="absolute inset-x-0 z-50 mt-1 overflow-hidden rounded-md border border-[#c9d4de] bg-white shadow-lg"
                        >
                            <Link
                                v-for="item in searchMatches"
                                :key="item.href"
                                :href="item.href"
                                class="flex items-center gap-2 px-3 py-2 text-[12.5px] text-slate-700 transition hover:bg-[#eaf5fc] hover:text-[#156c9b]"
                                @click="search = ''"
                            >
                                <Icon
                                    :name="item.icon"
                                    :size="14"
                                    class="text-[#2a87ba]"
                                />
                                {{ item.name }}
                            </Link>
                        </div>
                    </div>

                    <div class="ml-auto hidden items-center gap-2 lg:flex">
                        <label
                            for="header-domain"
                            class="text-[12px] font-semibold text-white/90"
                        >
                            Domain
                        </label>
                        <select
                            id="header-domain"
                            v-model="selectedDomain"
                            class="w-[190px] rounded border border-[#0f5c85] bg-white px-2 py-1.5 text-[12px] text-slate-700 shadow-inner focus:border-white focus:outline-none"
                        >
                            <option value="">Select a domain</option>
                            <option
                                v-for="domain in domains"
                                :key="domain.id"
                                :value="String(domain.id)"
                            >
                                {{ domain.domain }}
                            </option>
                        </select>
                    </div>

                    <div class="relative flex shrink-0 items-center gap-2.5">
                        <button
                            type="button"
                            class="flex items-center gap-2.5 rounded px-1 py-1 transition hover:bg-white/10"
                            :aria-expanded="menuOpen"
                            aria-haspopup="menu"
                            @click="menuOpen = !menuOpen"
                        >
                            <span
                                class="flex h-8 w-8 items-center justify-center rounded-full bg-gradient-to-b from-[#f3c68a] to-[#e0a049] text-[13px] font-bold text-[#6b4413] ring-2 ring-white/40"
                            >
                                {{ userName.slice(0, 1).toUpperCase() }}
                            </span>
                            <span class="hidden text-left leading-tight sm:block">
                                <span class="block text-[12.5px] font-medium text-white">
                                    Hello, {{ userName }}
                                </span>
                                <span class="block font-mono text-[10.5px] text-[#c4e9fb]">
                                    {{ userRole }} · {{ panelHost }}
                                </span>
                            </span>
                        </button>

                        <div
                            v-if="menuOpen"
                            class="absolute top-full right-0 z-50 mt-2 w-60 overflow-hidden rounded-md border border-[#c9d4de] bg-white shadow-lg"
                            role="menu"
                            @mouseleave="menuOpen = false"
                        >
                            <div class="border-b border-[#eef1f4] px-3 py-2.5">
                                <p class="truncate text-[12.5px] font-semibold text-slate-800">{{ userName }}</p>
                                <p class="truncate text-[11px] text-slate-500">{{ userEmail }}</p>
                                <p class="mt-1 text-[10.5px] font-medium tracking-wide text-[#1b7fb8] uppercase">
                                    {{ userRole }}
                                </p>
                            </div>
                            <Link
                                href="/account"
                                class="flex items-center gap-2 px-3 py-2 text-[12.5px] text-slate-700 transition hover:bg-[#eaf5fc] hover:text-[#156c9b]"
                                @click="menuOpen = false"
                            >
                                <Icon name="shield" :size="14" class="text-[#2a87ba]" />
                                Your account
                                <span
                                    v-if="alertCount > 0"
                                    class="ml-auto rounded-full bg-rose-100 px-1.5 py-0.5 text-[10px] font-semibold text-rose-700"
                                    :title="`${alertCount} new alert(s)`"
                                >
                                    {{ alertCount }}
                                </span>
                            </Link>
                            <Link
                                v-if="page.props.auth?.user?.role === 'admin' || page.props.auth?.user?.role === 'reseller'"
                                href="/api-tokens"
                                class="flex items-center gap-2 px-3 py-2 text-[12.5px] text-slate-700 transition hover:bg-[#eaf5fc] hover:text-[#156c9b]"
                                @click="menuOpen = false"
                            >
                                <Icon name="key" :size="14" class="text-[#2a87ba]" />
                                API tokens
                            </Link>
                            <button
                                type="button"
                                class="flex w-full items-center gap-2 px-3 py-2 text-left text-[12.5px] text-slate-700 transition hover:bg-[#eaf5fc] hover:text-[#156c9b]"
                                @click="signOut"
                            >
                                <Icon name="arrow" :size="14" class="text-[#2a87ba]" />
                                Sign out
                            </button>
                        </div>
                    </div>
                </div>
            </div>
        </header>

        <div class="flex items-start">
            <aside
                class="sticky top-[62px] hidden h-[calc(100vh-62px)] w-[240px] shrink-0 flex-col overflow-y-auto border-r border-[#d8e0e7] bg-white lg:flex"
                aria-label="Main navigation"
            >
                <nav class="flex-1 py-3">
                    <div v-for="group in navGroups" :key="group.label" class="mb-3 last:mb-0">
                        <p
                            class="px-4 pb-1.5 text-[10px] font-semibold tracking-[0.1em] text-[#7b93a5] uppercase"
                        >
                            {{ group.label }}
                        </p>
                        <Link
                            v-for="item in group.items"
                            :key="item.href"
                            :href="item.href"
                            class="mx-2 flex items-center gap-2.5 rounded px-2.5 py-[7px] text-[12.5px] font-medium transition"
                            :class="
                                isActive(item.href)
                                    ? 'bg-[#e3f1fb] text-[#12628f] shadow-[inset_3px_0_0_#2389c2]'
                                    : 'text-slate-600 hover:bg-[#f2f7fb] hover:text-[#156c9b]'
                            "
                            :aria-current="isActive(item.href) ? 'page' : undefined"
                        >
                            <Icon
                                :name="item.icon"
                                :size="15"
                                :class="isActive(item.href) ? 'text-[#2389c2]' : 'text-[#7b93a5]'"
                            />
                            {{ item.name }}
                        </Link>
                    </div>
                </nav>
                <div class="border-t border-[#eef1f4] px-4 py-2.5 font-mono text-[10.5px] text-[#93a8b8]">
                    v{{ panelVersion }}
                </div>
            </aside>

            <main class="min-w-0 flex-1 px-3 py-4 sm:px-5">
                <div
                    class="mb-3 flex flex-wrap items-end justify-between gap-3 border-b border-[#d8e0e7] pb-3"
                >
                    <div>
                        <h1
                            class="text-[18px] leading-6 font-semibold tracking-tight text-[#1d3d52]"
                        >
                            {{ title }}
                        </h1>
                        <p v-if="subtitle" class="mt-0.5 text-[12px] text-slate-500">
                            {{ subtitle }}
                        </p>
                    </div>
                    <div class="flex flex-wrap items-center gap-2">
                        <slot name="actions" />
                    </div>
                </div>

                <slot />
            </main>
        </div>

        <div
            v-if="navOpen"
            class="fixed inset-0 z-50 lg:hidden"
            role="dialog"
            aria-modal="true"
        >
            <div class="absolute inset-0 bg-slate-900/45" @click="navOpen = false" />
            <aside
                class="relative flex h-full w-[260px] flex-col overflow-y-auto bg-white shadow-xl"
                aria-label="Main navigation"
            >
                <div class="flex h-[62px] shrink-0 items-center justify-between bg-[#156c9b] px-4">
                    <span class="text-[15px] font-bold text-white">FreeNetly</span>
                    <button
                        type="button"
                        class="flex h-8 w-8 items-center justify-center rounded text-white/90 transition hover:bg-white/15"
                        aria-label="Close menu"
                        @click="navOpen = false"
                    >
                        <Icon name="x" :size="16" />
                    </button>
                </div>
                <nav class="flex-1 py-3">
                    <div v-for="group in navGroups" :key="group.label" class="mb-3 last:mb-0">
                        <p
                            class="px-4 pb-1.5 text-[10px] font-semibold tracking-[0.1em] text-[#7b93a5] uppercase"
                        >
                            {{ group.label }}
                        </p>
                        <Link
                            v-for="item in group.items"
                            :key="item.href"
                            :href="item.href"
                            class="mx-2 flex items-center gap-2.5 rounded px-2.5 py-[7px] text-[12.5px] font-medium transition"
                            :class="
                                isActive(item.href)
                                    ? 'bg-[#e3f1fb] text-[#12628f] shadow-[inset_3px_0_0_#2389c2]'
                                    : 'text-slate-600 hover:bg-[#f2f7fb] hover:text-[#156c9b]'
                            "
                            :aria-current="isActive(item.href) ? 'page' : undefined"
                            @click="navOpen = false"
                        >
                            <Icon
                                :name="item.icon"
                                :size="15"
                                :class="isActive(item.href) ? 'text-[#2389c2]' : 'text-[#7b93a5]'"
                            />
                            {{ item.name }}
                        </Link>
                    </div>
                </nav>
            </aside>
        </div>

        <div
            class="pointer-events-none fixed inset-x-0 bottom-0 z-50 flex flex-col items-center gap-2 p-4 sm:items-end"
        >
            <TransitionGroup
                enter-active-class="transition duration-200 ease-out"
                enter-from-class="translate-y-2 opacity-0"
                leave-active-class="transition duration-150 ease-in"
                leave-to-class="translate-y-1 opacity-0"
            >
                <div
                    v-for="toast in toasts"
                    :key="toast.id"
                    class="pointer-events-auto flex w-full max-w-sm items-start gap-2.5 rounded-md border bg-white px-4 py-3 shadow-lg"
                    :class="
                        toast.tone === 'error'
                            ? 'border-rose-200'
                            : toast.tone === 'secret' || toast.tone === 'info'
                              ? 'border-sky-200'
                              : 'border-emerald-200'
                    "
                >
                    <span
                        class="mt-0.5 flex h-5 w-5 shrink-0 items-center justify-center rounded-full text-white"
                        :class="
                            toast.tone === 'error'
                                ? 'bg-rose-500'
                                : toast.tone === 'secret' || toast.tone === 'info'
                                  ? 'bg-sky-600'
                                  : 'bg-emerald-500'
                        "
                    >
                        <Icon
                            :name="toast.tone === 'error' ? 'x' : 'check'"
                            :size="12"
                        />
                    </span>
                    <p
                        class="min-w-0 flex-1 text-[12.5px] leading-5 break-words text-slate-700"
                    >
                        {{ toast.message }}
                    </p>
                    <button
                        type="button"
                        class="rounded p-0.5 text-slate-400 hover:text-slate-600"
                        aria-label="Dismiss notification"
                        @click="
                            toasts = toasts.filter((item) => item.id !== toast.id)
                        "
                    >
                        <Icon name="x" :size="13" />
                    </button>
                </div>
            </TransitionGroup>
        </div>
    </div>
</template>
