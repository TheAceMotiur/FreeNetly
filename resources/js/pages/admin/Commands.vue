<script setup lang="ts">
import { ref } from 'vue';
import Icon from '@/components/ui/Icon.vue';
import PanelSection from '@/components/ui/PanelSection.vue';
import AppLayout from '@/layouts/AppLayout.vue';
import type { HostCommandRow } from '@/types/panel';

const props = defineProps<{
    install: {
        id: number;
        status: string;
        hostApplied: boolean;
        createdAt: string | null;
        message: string | null;
    } | null;
    commands: HostCommandRow[];
    reloadCommand: string;
}>();

const copiedKey = ref<string | null>(null);

async function copy(text: string, key: string): Promise<void> {
    try {
        await navigator.clipboard.writeText(text);
        copiedKey.value = key;
        window.setTimeout(() => {
            copiedKey.value = null;
        }, 2000);
    } catch {
        copiedKey.value = null;
    }
}

function tone(status: string): string {
    return status === 'failed'
        ? 'bg-rose-50 text-rose-700'
        : status === 'skipped'
          ? 'bg-slate-100 text-slate-600'
          : 'bg-amber-50 text-amber-700';
}
</script>

<template>
    <AppLayout
        title="Host steps"
        subtitle="Steps the installer could not run itself, with the command to paste on the server as root."
    >
        <div class="space-y-4">
            <PanelSection
                v-if="install"
                title="Last install"
                :badge="`#${install.id} · ${install.status}`"
            >
                <div class="grid gap-3 text-[12.5px] sm:grid-cols-3">
                    <div>
                        <p class="text-[11px] tracking-wide text-slate-500 uppercase">Started</p>
                        <p class="mt-0.5 text-slate-700">{{ install.createdAt ?? '—' }}</p>
                    </div>
                    <div>
                        <p class="text-[11px] tracking-wide text-slate-500 uppercase">Host applied</p>
                        <p class="mt-0.5" :class="install.hostApplied ? 'text-emerald-700' : 'text-amber-700'">
                            {{ install.hostApplied ? 'Yes, the panel ran the steps' : 'No, steps are queued' }}
                        </p>
                    </div>
                    <div>
                        <p class="text-[11px] tracking-wide text-slate-500 uppercase">Message</p>
                        <p class="mt-0.5 text-slate-700">{{ install.message ?? 'No message' }}</p>
                    </div>
                </div>
            </PanelSection>

            <PanelSection
                title="Commands to run"
                :badge="`${commands.length} open`"
            >
                <div v-if="commands.length === 0" class="py-6 text-center text-[12.5px] text-slate-500">
                    Nothing is open. The installer ran every step on the host.
                </div>

                <div v-else class="space-y-3">
                    <article
                        v-for="step in commands"
                        :key="step.id"
                        class="rounded border border-[#d8e0e7] bg-[#fbfcfd] p-3"
                    >
                        <div class="flex flex-wrap items-center gap-2">
                            <span class="text-[12.5px] font-semibold text-slate-800">{{ step.label }}</span>
                            <span class="rounded px-1.5 py-0.5 text-[10.5px] font-medium" :class="tone(step.status)">
                                {{ step.status }}
                            </span>
                            <button
                                v-if="step.command"
                                type="button"
                                class="ml-auto inline-flex items-center gap-1.5 rounded border border-[#c2ccd5] bg-white px-2.5 py-1 text-[11.5px] font-medium text-slate-600 transition hover:border-[#9fb1c0] hover:text-[#156c9b]"
                                @click="copy(step.command, `step-${step.id}`)"
                            >
                                <Icon :name="copiedKey === `step-${step.id}` ? 'check' : 'copy'" :size="12" />
                                {{ copiedKey === `step-${step.id}` ? 'Copied' : 'Copy' }}
                            </button>
                        </div>
                        <p class="mt-1.5 text-[12px] leading-5 text-slate-600">{{ step.detail }}</p>
                        <code
                            v-if="step.command"
                            class="mt-2 block rounded bg-[#0b1220] px-2.5 py-2 font-mono text-[11px] break-all text-slate-200"
                        >
                            {{ step.command }}
                        </code>
                    </article>
                </div>
            </PanelSection>

            <PanelSection title="Reload after the steps">
                <p class="text-[12.5px] text-slate-600">
                    The web servers read their files again after this command. A failed test
                    stops the reload, so the old configuration stays live.
                </p>
                <div class="mt-2 flex flex-col gap-2 sm:flex-row sm:items-start">
                    <code class="min-w-0 flex-1 rounded bg-[#0b1220] px-2.5 py-2 font-mono text-[11px] break-all text-slate-200">
                        {{ reloadCommand }}
                    </code>
                    <button
                        type="button"
                        class="inline-flex shrink-0 items-center gap-1.5 rounded border border-[#c2ccd5] bg-white px-2.5 py-1.5 text-[11.5px] font-medium text-slate-600 transition hover:border-[#9fb1c0] hover:text-[#156c9b]"
                        @click="copy(reloadCommand, 'reload')"
                    >
                        <Icon :name="copiedKey === 'reload' ? 'check' : 'copy'" :size="12" />
                        {{ copiedKey === 'reload' ? 'Copied' : 'Copy' }}
                    </button>
                </div>
            </PanelSection>
        </div>
    </AppLayout>
</template>
