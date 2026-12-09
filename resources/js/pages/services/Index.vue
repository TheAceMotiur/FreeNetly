<script setup lang="ts">
import EngineBadge from '@/components/ui/EngineBadge.vue';
import Icon from '@/components/ui/Icon.vue';
import AppLayout from '@/layouts/AppLayout.vue';
import type {
    EngineOption,
    InstalledStack,
    RuntimeInfo,
    ServiceSummary,
} from '@/types/panel';

const props = defineProps<{
    summary: ServiceSummary;
    engines: EngineOption[];
    stack: InstalledStack;
    runtime: RuntimeInfo;
}>();
</script>

<template>
    <AppLayout
        title="Services"
        :subtitle="`${summary.installed} of ${summary.total} hosting services detected on ${runtime.host}`"
    >
        <div
            class="mb-3 flex flex-wrap items-center gap-x-4 gap-y-2 rounded-lg border border-[#bcd9ec] bg-[#eaf5fc] px-4 py-2.5 text-[12px] text-[#1d5b7a]"
        >
            <span class="font-semibold">{{ stack.label }} stack</span>
            <span
                v-for="component in stack.components"
                :key="component.key"
                class="rounded-full bg-white px-2 py-0.5 text-[11px] font-medium ring-1 ring-[#bcd9ec] ring-inset"
            >
                {{ component.label }}: {{ component.version }}
            </span>
            <span class="ml-auto text-[11px] text-[#4d7c93]">
                {{ stack.methodLabel }} install · {{ stack.installedAt }}
            </span>
        </div>

        <div class="grid gap-3 sm:grid-cols-2 xl:grid-cols-4">
            <div
                class="rounded-2xl border border-slate-200 bg-white p-4 shadow-sm"
            >
                <p class="text-[11px] tracking-wide text-slate-400 uppercase">
                    Detected services
                </p>
                <p class="mt-1 text-xl font-semibold text-slate-900">
                    {{ summary.installed }}
                    <span class="text-[12px] font-normal text-slate-400">
                        / {{ summary.total }}
                    </span>
                </p>
            </div>
            <div
                class="rounded-2xl border border-slate-200 bg-white p-4 shadow-sm"
            >
                <p class="text-[11px] tracking-wide text-slate-400 uppercase">
                    PHP runtime
                </p>
                <p class="mt-1 font-mono text-[15px] font-semibold text-slate-900">
                    {{ runtime.php }}
                </p>
            </div>
            <div
                class="rounded-2xl border border-slate-200 bg-white p-4 shadow-sm"
            >
                <p class="text-[11px] tracking-wide text-slate-400 uppercase">
                    Laravel
                </p>
                <p class="mt-1 font-mono text-[15px] font-semibold text-slate-900">
                    {{ runtime.laravel }}
                </p>
            </div>
            <div
                class="rounded-2xl border border-slate-200 bg-white p-4 shadow-sm"
            >
                <p class="text-[11px] tracking-wide text-slate-400 uppercase">
                    Panel
                </p>
                <p class="mt-1 text-xl font-semibold text-slate-900">
                    v{{ runtime.panelVersion }}
                    <span class="text-[12px] font-normal text-slate-400">
                        · {{ runtime.os }}
                    </span>
                </p>
            </div>
        </div>

        <div class="mt-4 grid gap-4 lg:grid-cols-2">
            <section
                v-for="category in summary.categories"
                :key="category.name"
                class="rounded-2xl border border-slate-200 bg-white shadow-sm"
            >
                <div class="border-b border-slate-200 px-5 py-3.5">
                    <h2 class="text-sm font-semibold text-slate-900">
                        {{ category.name }}
                    </h2>
                    <p class="mt-0.5 text-[11.5px] text-slate-500">
                        {{
                            category.services.filter((service) => service.installed)
                                .length
                        }}
                        of {{ category.services.length }} installed
                    </p>
                </div>
                <ul class="divide-y divide-slate-100">
                    <li
                        v-for="service in category.services"
                        :key="service.key"
                        class="flex items-start gap-3 px-5 py-3.5"
                    >
                        <span
                            class="mt-0.5 flex h-7 w-7 shrink-0 items-center justify-center rounded-lg"
                            :class="
                                service.installed
                                    ? 'bg-emerald-50 text-emerald-600'
                                    : 'bg-slate-100 text-slate-400'
                            "
                        >
                            <Icon
                                :name="service.installed ? 'check' : 'x'"
                                :size="14"
                            />
                        </span>
                        <div class="min-w-0 flex-1">
                            <p
                                class="text-[12.5px] font-medium text-slate-800"
                            >
                                {{ service.label }}
                            </p>
                            <p
                                class="mt-0.5 truncate font-mono text-[10.5px] text-slate-400"
                                :title="service.path ?? undefined"
                            >
                                {{ service.path ?? `looked for ${service.binaries.join(', ')}` }}
                            </p>
                        </div>
                        <span
                            class="shrink-0 rounded-full px-2 py-0.5 text-[10.5px] font-medium"
                            :class="
                                service.installed
                                    ? 'bg-emerald-50 text-emerald-700'
                                    : 'bg-slate-100 text-slate-500'
                            "
                        >
                            {{ service.installed ? 'Installed' : 'Not found' }}
                        </span>
                    </li>
                </ul>
            </section>
        </div>

        <section
            class="mt-4 overflow-hidden rounded-2xl border border-slate-200 bg-white shadow-sm"
        >
            <div class="border-b border-slate-200 px-5 py-3.5">
                <h2 class="text-sm font-semibold text-slate-900">
                    Engine reference
                </h2>
                <p class="mt-0.5 text-[11.5px] text-slate-500">
                    Where {{ stack.engineLabel }} keeps its virtual hosts and how
                    to apply changes on this server.
                </p>
            </div>
            <div class="overflow-x-auto">
                <table class="w-full text-left text-[12.5px]">
                    <thead
                        class="bg-slate-50/80 text-[10.5px] tracking-wide text-slate-500 uppercase"
                    >
                        <tr>
                            <th class="px-5 py-2.5 font-medium">Engine</th>
                            <th class="px-3 py-2.5 font-medium">
                                Virtual host directory
                            </th>
                            <th class="px-3 py-2.5 font-medium">PHP handler</th>
                            <th class="px-5 py-2.5 font-medium">Reload</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100">
                        <tr
                            v-for="engine in engines"
                            :key="engine.value"
                            class="hover:bg-slate-50/60"
                        >
                            <td class="px-5 py-3">
                                <EngineBadge
                                    :engine="engine.value"
                                    :label="engine.label"
                                />
                            </td>
                            <td
                                class="max-w-[220px] truncate px-3 py-3 font-mono text-[11px] text-slate-500"
                                :title="engine.configDirectory"
                            >
                                {{ engine.configDirectory }}
                            </td>
                            <td class="px-3 py-3 text-[11.5px] text-slate-600">
                                {{ engine.phpHandler }}
                            </td>
                            <td class="px-5 py-3">
                                <code
                                    class="rounded-md bg-slate-900 px-2 py-1 font-mono text-[10.5px] text-slate-200"
                                >
                                    {{ engine.restartCommand }}
                                </code>
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>
        </section>
    </AppLayout>
</template>
