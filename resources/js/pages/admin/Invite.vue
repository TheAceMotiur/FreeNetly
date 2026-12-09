<script setup lang="ts">
import { Link } from '@inertiajs/vue3';
import { ref } from 'vue';
import Icon from '@/components/ui/Icon.vue';
import PanelSection from '@/components/ui/PanelSection.vue';
import AppLayout from '@/layouts/AppLayout.vue';

const props = defineProps<{
    account: {
        id: number;
        name: string;
        email: string;
        suspended: boolean;
    };
    link: string;
    expiresAt: string;
}>();

const copied = ref(false);

async function copyLink(): Promise<void> {
    try {
        await navigator.clipboard.writeText(props.link);
        copied.value = true;
        window.setTimeout(() => {
            copied.value = false;
        }, 2000);
    } catch {
        copied.value = false;
    }
}
</script>

<template>
    <AppLayout
        title="One-time password link"
        :subtitle="`Send this link to ${account.email}. The account holder chooses the password.`"
    >
        <template #actions>
            <Link
                href="/admin/users"
                class="inline-flex items-center gap-1.5 rounded border border-[#c2ccd5] bg-white px-3 py-1.5 text-[12px] font-semibold text-slate-700 shadow-sm transition hover:border-[#9fb1c0] hover:text-[#156c9b]"
            >
                <Icon name="arrow" :size="14" class="rotate-180" />
                All accounts
            </Link>
        </template>

        <div class="grid gap-4 lg:grid-cols-[minmax(0,1fr)_320px]">
            <PanelSection title="Link">
                <p class="text-[12.5px] text-slate-600">
                    The link opens a page where {{ account.name }} sets a new password. It stops
                    working after {{ expiresAt }}.
                </p>
                <div
                    class="mt-3 flex flex-col gap-2 rounded border border-[#d8e0e7] bg-[#fbfcfd] p-3 sm:flex-row sm:items-start"
                >
                    <code class="min-w-0 flex-1 font-mono text-[11.5px] break-all text-slate-700">
                        {{ link }}
                    </code>
                    <button
                        type="button"
                        class="inline-flex shrink-0 items-center gap-1.5 rounded border border-[#1d6f9d] bg-gradient-to-b from-[#3d9ccd] to-[#2a87ba] px-3 py-1.5 text-[12px] font-semibold text-white shadow-sm transition hover:from-[#46a6d7] hover:to-[#2f91c5]"
                        @click="copyLink"
                    >
                        <Icon :name="copied ? 'check' : 'copy'" :size="13" />
                        {{ copied ? 'Copied' : 'Copy link' }}
                    </button>
                </div>
                <p class="mt-3 text-[11.5px] text-slate-500">
                    A signed link needs no mail server. Any other password the account had keeps
                    working until the link is used.
                </p>
            </PanelSection>

            <PanelSection title="Account">
                <dl class="space-y-2 text-[12.5px]">
                    <div class="flex justify-between gap-2">
                        <dt class="text-slate-500">Name</dt>
                        <dd class="truncate font-medium text-slate-800">{{ account.name }}</dd>
                    </div>
                    <div class="flex justify-between gap-2">
                        <dt class="text-slate-500">E-mail</dt>
                        <dd class="truncate font-mono text-[11.5px] text-slate-700">{{ account.email }}</dd>
                    </div>
                    <div class="flex justify-between gap-2">
                        <dt class="text-slate-500">Access</dt>
                        <dd class="font-medium" :class="account.suspended ? 'text-amber-700' : 'text-emerald-700'">
                            {{ account.suspended ? 'Suspended' : 'Active' }}
                        </dd>
                    </div>
                </dl>
                <p v-if="account.suspended" class="mt-3 rounded border border-amber-200 bg-amber-50 px-3 py-2 text-[11.5px] text-amber-800">
                    This account is suspended. The link opens, but the password cannot be set
                    until you reactivate the account.
                </p>
            </PanelSection>
        </div>
    </AppLayout>
</template>
