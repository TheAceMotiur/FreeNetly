<script setup lang="ts">
import { computed, onBeforeUnmount, watch } from 'vue';
import { Link, router, useForm } from '@inertiajs/vue3';
import Icon from '@/components/ui/Icon.vue';
import PanelSection from '@/components/ui/PanelSection.vue';
import AppLayout from '@/layouts/AppLayout.vue';
import { services as servicesRoute } from '@/routes';
import {
    destroy as installerDestroy,
    regenerate as installerRegenerate,
    store as installerStore,
} from '@/routes/installer';
import type {
    InstalledStack,
    StackDefinition,
    StackHealthReport,
    StackInstallRecord,
} from '@/types/panel';

const props = defineProps<{
    stack: StackDefinition;
    current: InstalledStack;
    health: StackHealthReport;
    websiteCount: number;
    engineCounts: Record<string, number>;
    mismatchCount: number;
    lastInstall: StackInstallRecord | null;
}>();

const form = useForm({});

const running = computed(() => props.lastInstall?.running === true);

let timer: ReturnType<typeof setInterval> | null = null;

function startPolling(): void {
    if (timer !== null) {
        return;
    }

    timer = setInterval(() => {
        router.reload({ only: ['lastInstall', 'current', 'health'] });
    }, 2000);
}

function stopPolling(): void {
    if (timer !== null) {
        clearInterval(timer);
        timer = null;
    }
}

watch(running, (value) => (value ? startPolling() : stopPolling()), {
    immediate: true,
});

onBeforeUnmount(stopPolling);

function install(): void {
    if (form.processing) {
        return;
    }

    form.post(installerStore().url, { preserveScroll: true });
}

function regenerate(): void {
    router.post(installerRegenerate().url, {}, { preserveScroll: true });
}

function forget(): void {
    const confirmed = window.confirm(
        'Forget the hybrid stack? Packages, web server files, certificates and data stay on disk.',
    );

    if (!confirmed) {
        return;
    }

    router.delete(installerDestroy().url, { preserveScroll: true });
}

function queued(): number {
    return props.stack.components.filter((component) => !component.installed)
        .length;
}

function toneFor(status: string): string {
    switch (status) {
        case 'ok':
        case 'succeeded':
        case 'running':
        case 'installed':
            return 'bg-emerald-50 text-emerald-700 border-emerald-200';
        case 'pending':
        case 'warn':
        case 'stopped':
            return 'bg-amber-50 text-amber-700 border-amber-200';
        case 'failed':
        case 'missing':
        case 'fail':
            return 'bg-rose-50 text-rose-700 border-rose-200';
        default:
            return 'bg-slate-50 text-slate-600 border-slate-200';
    }
}
</script>

<template>
    <AppLayout
        title="One-click installer"
        subtitle="Nginx serves in front, Apache runs PHP behind it. One install sets up everything the panel manages."
    >
        <template #actions>
            <button
                v-if="current.installed"
                type="button"
                class="inline-flex items-center gap-1.5 rounded border border-[#c2ccd5] bg-white px-3 py-1.5 text-[12px] font-semibold text-slate-700 shadow-sm transition hover:border-[#9fb1c0] hover:text-[#156c9b]"
                @click="regenerate"
            >
                <Icon name="file" :size="14" />
                Regenerate configs
            </button>
            <Link
                :href="servicesRoute().url"
                class="inline-flex items-center gap-1.5 rounded border border-[#c2ccd5] bg-white px-3 py-1.5 text-[12px] font-semibold text-slate-700 shadow-sm transition hover:border-[#9fb1c0] hover:text-[#156c9b]"
            >
                <Icon name="server" :size="14" />
                Detected services
            </Link>
        </template>

        <div
            v-if="current.installed"
            class="mb-4 flex flex-wrap items-center gap-x-5 gap-y-2 rounded-md border border-[#bcd9ec] bg-gradient-to-b from-[#eaf5fc] to-[#dceefb] px-4 py-3 text-[12px] text-[#1d5b7a]"
        >
            <span class="inline-flex items-center gap-1.5">
                <span
                    class="flex h-4 w-4 items-center justify-center rounded-full bg-[#2f8b45] text-white"
                >
                    <Icon name="check" :size="10" />
                </span>
                <strong class="font-semibold">Hybrid stack installed</strong>
            </span>
            <span class="text-[#3f7690]">
                {{ current.installedAt }} · PHP
                {{ current.phpVersions.join(', ') }}
            </span>
            <span
                v-if="mismatchCount > 0"
                class="rounded-full bg-amber-50 px-2 py-0.5 text-[11px] font-semibold text-amber-700 ring-1 ring-amber-200 ring-inset"
            >
                {{ mismatchCount }} legacy site(s) not yet on the hybrid setup
            </span>
            <span
                v-else
                class="rounded-full bg-white px-2 py-0.5 text-[11px] font-medium ring-1 ring-[#bcd9ec] ring-inset"
            >
                All {{ websiteCount }} site(s) on Apache + Nginx
            </span>
        </div>

        <div
            v-if="lastInstall && running"
            class="mb-4 rounded-md border border-[#bcd9ec] bg-white px-4 py-3 shadow-[0_1px_2px_rgba(15,40,60,0.06)]"
        >
            <div class="flex items-center justify-between gap-3 text-[12px]">
                <p class="font-semibold text-slate-700">
                    Install #{{ lastInstall.id }} ·
                    {{ lastInstall.stage ?? 'Working' }}
                </p>
                <span class="font-mono text-[11px] text-slate-500">
                    {{ lastInstall.progress }}%
                </span>
            </div>
            <div class="mt-2 h-2 w-full overflow-hidden rounded-full bg-slate-100">
                <div
                    class="h-full rounded-full bg-[#2a87ba] transition-all"
                    :style="{ width: `${lastInstall.progress}%` }"
                />
            </div>
            <p class="mt-2 text-[11px] text-slate-500">
                Running in its own process. Full output:
                <span class="font-mono">{{ lastInstall.logPath }}</span>
            </p>
        </div>

        <div
            v-if="!current.installed"
            class="mb-4 flex items-start gap-2.5 rounded-md border border-[#f0ddb8] bg-[#fdf6e7] px-4 py-3 text-[12px] text-[#8a5a12]"
        >
            <span class="mt-0.5 shrink-0 text-[#b3771a]">
                <Icon name="alert" :size="16" />
            </span>
            <p class="leading-5">
                <strong class="font-semibold">Nothing installed yet.</strong>
                Press One-click install below. It records the Nginx + Apache
                hybrid stack, aligns every website and unlocks the rest of the
                panel.
            </p>
        </div>

        <div class="grid items-start gap-4 xl:grid-cols-[minmax(0,1fr)_368px]">
            <section
                class="overflow-hidden rounded-md border border-[#c9d4de] bg-white shadow-[0_1px_2px_rgba(15,40,60,0.06)]"
            >
                <header
                    class="flex items-center justify-between gap-3 border-b border-[#2078a8] bg-gradient-to-b from-[#3d9ccd] to-[#2a87ba] px-4 py-2.5"
                >
                    <div class="flex items-center gap-2">
                        <h2
                            class="text-[13.5px] font-semibold tracking-wide text-white drop-shadow-[0_1px_0_rgba(0,0,0,0.15)]"
                        >
                            {{ stack.label }}
                        </h2>
                        <span
                            class="rounded-full bg-white/20 px-2 py-0.5 text-[10.5px] font-medium text-white"
                        >
                            {{ stack.tagline }}
                        </span>
                    </div>
                    <span class="font-mono text-[11px] text-[#c4e9fb]">
                        {{ stack.engineLabel }}
                    </span>
                </header>

                <div class="px-4 py-3.5">
                    <p class="text-[12px] leading-5 text-slate-600">
                        {{ stack.description }}
                    </p>

                    <div class="mt-3 divide-y divide-[#eef1f4]">
                        <div
                            v-for="component in stack.components"
                            :key="component.key"
                            class="flex items-center gap-2.5 py-2"
                        >
                            <span
                                class="flex h-7 w-7 shrink-0 items-center justify-center rounded-md border border-[#d5dbe2] bg-[#f5f7f9] text-[#556575]"
                            >
                                <Icon :name="component.icon" :size="15" />
                            </span>
                            <div class="min-w-0 flex-1">
                                <p class="text-[12px] font-medium text-slate-700">
                                    {{ component.label }}
                                </p>
                                <p class="truncate font-mono text-[10.5px] text-slate-400">
                                    {{ component.version }}
                                    <span v-if="component.port">
                                        · :{{ component.port }}
                                    </span>
                                </p>
                            </div>
                            <span
                                class="shrink-0 rounded-full border px-2 py-0.5 text-[10.5px] font-semibold"
                                :class="
                                    component.installed
                                        ? 'bg-emerald-50 text-emerald-700 border-emerald-200'
                                        : 'bg-slate-50 text-slate-500 border-slate-200'
                                "
                            >
                                {{ component.installed ? 'on host' : 'queued' }}
                            </span>
                        </div>
                    </div>

                    <p class="mt-3 text-[11px] leading-4 text-slate-500">
                        {{ queued() }} of {{ stack.components.length }} packages
                        are not on this host yet.
                        <template v-if="current.hostActions">
                            This installer installs them, writes the web server
                            files, tests them and reloads the services.
                        </template>
                        <template v-else>
                            This panel cannot change the host, so every command
                            is queued for an administrator.
                        </template>
                    </p>

                    <button
                        type="button"
                        :disabled="form.processing"
                        class="mt-3 inline-flex w-full items-center justify-center gap-2 rounded border border-[#3f8f3a] bg-gradient-to-b from-[#63b95c] to-[#4f9f49] px-4 py-2.5 text-[13px] font-semibold text-white shadow-sm transition hover:from-[#6cc465] hover:to-[#55a94f] disabled:cursor-not-allowed disabled:opacity-60"
                        @click="install"
                    >
                        <Icon name="bolt" :size="15" />
                        {{
                            form.processing
                                ? 'Installing…'
                                : current.installed
                                  ? 'Run installer again'
                                  : 'One-click install'
                        }}
                    </button>

                    <p
                        v-if="current.installed"
                        class="mt-2 text-center text-[11px] text-slate-400"
                    >
                        Re-running keeps existing sites on the hybrid setup and
                        only realigns anything that drifted.
                    </p>

                    <p
                        v-if="current.installed && !running"
                        class="mt-2 text-center"
                    >
                        <button
                            type="button"
                            class="text-[11px] font-semibold text-slate-400 underline decoration-dotted underline-offset-2 hover:text-rose-600"
                            @click="forget"
                        >
                            Forget this stack
                        </button>
                    </p>
                </div>
            </section>

            <aside class="space-y-4">
                <PanelSection
                    title="Stack health"
                    :badge="`${health.running}/${health.total} running`"
                    collapsible
                >
                    <div class="divide-y divide-[#eef1f4]">
                        <div
                            v-for="row in health.components"
                            :key="row.key"
                            class="flex items-start justify-between gap-2 py-2 first:pt-0 last:pb-0"
                        >
                            <div class="min-w-0">
                                <p class="text-[12px] font-medium text-slate-700">
                                    {{ row.label }}
                                </p>
                                <p class="truncate font-mono text-[10.5px] text-slate-400">
                                    {{ row.version }}
                                    <span v-if="row.port">
                                        · :{{ row.port }}
                                        {{ row.listening ? 'open' : 'closed' }}
                                    </span>
                                </p>
                                <p
                                    v-if="row.drift && row.expected"
                                    class="font-mono text-[10px] text-amber-600"
                                >
                                    expected {{ row.expected }}
                                </p>
                            </div>
                            <span
                                class="shrink-0 rounded-full border px-2 py-0.5 text-[10.5px] font-semibold"
                                :class="toneFor(row.status)"
                            >
                                {{ row.status }}
                            </span>
                        </div>
                    </div>
                    <p v-if="!current.installed" class="text-[12px] text-slate-500">
                        Health appears after the first install.
                    </p>
                    <p class="mt-2 text-[11px] text-slate-400">
                        Checked {{ health.checkedAt ?? 'never' }}.
                        <template v-if="current.hostActions">
                            This panel can install packages and reload the
                            services itself.
                        </template>
                        <template v-else>
                            Installing packages and reloading services needs an
                            administrator on the host.
                        </template>
                    </p>
                </PanelSection>

                <PanelSection v-if="lastInstall" title="Installer output" collapsible>
                    <p class="text-[11.5px] text-slate-500">
                        #{{ lastInstall.id }} · {{ lastInstall.createdAt }} ·
                        <span
                            class="font-semibold"
                            :class="
                                lastInstall.status === 'succeeded'
                                    ? 'text-emerald-600'
                                    : 'text-rose-600'
                            "
                        >
                            {{ lastInstall.status }}
                        </span>
                    </p>
                    <ol class="mt-2 divide-y divide-[#eef1f4]">
                        <li
                            v-for="step in lastInstall.steps"
                            :key="step.key"
                            class="flex items-start justify-between gap-2 py-1.5 text-[11.5px]"
                        >
                            <div class="min-w-0">
                                <p class="font-medium text-slate-700">
                                    {{ step.label }}
                                </p>
                                <p class="break-words text-[10.5px] leading-4 text-slate-500">
                                    {{ step.detail }}
                                </p>
                                <p
                                    v-if="step.command"
                                    class="truncate font-mono text-[10px] text-slate-400"
                                    :title="step.command"
                                >
                                    {{ step.command }}
                                </p>
                                <pre
                                    v-if="step.output"
                                    class="mt-1 max-h-28 overflow-auto rounded bg-slate-50 p-1.5 font-mono text-[10px] leading-4 whitespace-pre-wrap break-words text-slate-500"
                                    >{{ step.output }}</pre
                                >
                            </div>
                            <span
                                class="shrink-0 rounded-full border px-1.5 py-0.5 text-[10px] font-semibold"
                                :class="toneFor(step.status)"
                            >
                                {{ step.status }}
                            </span>
                        </li>
                    </ol>
                </PanelSection>
            </aside>
        </div>

        <PanelSection
            title="How the hybrid setup works"
            badge="nothing to configure"
            collapsible
            class="mt-4"
        >
            <div class="-mx-4 -my-4 overflow-x-auto">
                <table class="w-full text-left text-[12.5px]">
                    <thead
                        class="border-b border-[#e0e6ec] bg-[#f7f9fb] text-[11px] tracking-wide text-slate-500 uppercase"
                    >
                        <tr>
                            <th class="px-4 py-2 font-semibold">Setting</th>
                            <th class="px-4 py-2 font-semibold">Value</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-[#eef1f4]">
                        <tr v-for="feature in stack.features" :key="feature.label">
                            <td class="px-4 py-2 text-slate-500">
                                {{ feature.label }}
                            </td>
                            <td class="px-4 py-2 text-slate-700">
                                {{ feature.value }}
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>
        </PanelSection>
    </AppLayout>
</template>
