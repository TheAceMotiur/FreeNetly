<script setup lang="ts">
import { router } from '@inertiajs/vue3';
import Icon from '@/components/ui/Icon.vue';
import PanelSection from '@/components/ui/PanelSection.vue';
import AppLayout from '@/layouts/AppLayout.vue';

defineProps<{
    blocked: Array<{ id: number; ip: string; attempts: number; active: boolean; until: string | null; reason: string | null }>;
    failures: Array<{ id: number; email: string; ip: string | null; at: string | null }>;
    policy: { max_attempts: number; block_minutes: number; min_password: number; force_admin_2fa: boolean };
}>();

function unblock(id: number): void {
    router.delete(`/admin/security/${id}`, { preserveScroll: true });
}
</script>

<template>
    <AppLayout title="Security" subtitle="Blocked addresses, recent failed sign-ins and the password rule.">
        <div class="mb-4 rounded-md border border-[#c9d4de] bg-white p-4 text-[12.5px] text-slate-600">
            After {{ policy.max_attempts }} failed sign-ins an address is blocked for {{ policy.block_minutes }} minutes.
            Passwords need {{ policy.min_password }} characters, an upper case letter, a lower case letter and a digit.
            Two-factor for administrators is {{ policy.force_admin_2fa ? 'required' : 'optional' }}.
        </div>

        <PanelSection title="Blocked addresses" :badge="`${blocked.length} total`">
            <ul class="divide-y divide-[#eef1f4] text-[12.5px]">
                <li v-for="row in blocked" :key="row.id" class="flex items-center justify-between gap-2 py-2.5">
                    <div>
                        <p class="font-mono text-slate-800">{{ row.ip }}</p>
                        <p class="text-[11px] text-slate-500">
                            {{ row.attempts }} attempt(s) · {{ row.active ? `until ${row.until}` : 'block ended' }}
                        </p>
                    </div>
                    <button type="button" class="inline-flex items-center gap-1.5 rounded border border-slate-300 bg-white px-2.5 py-1 text-[11.5px] font-medium text-slate-700 hover:bg-slate-50" @click="unblock(row.id)">
                        <Icon name="check" :size="12" />
                        Unblock
                    </button>
                </li>
            </ul>
            <p v-if="blocked.length === 0" class="py-4 text-[12.5px] text-slate-500">No address is blocked.</p>
        </PanelSection>

        <PanelSection title="Recent failed sign-ins">
            <ul class="divide-y divide-[#eef1f4] text-[12.5px]">
                <li v-for="row in failures" :key="row.id" class="flex flex-wrap items-center justify-between gap-2 py-2">
                    <span class="text-slate-700">{{ row.email }}</span>
                    <span class="font-mono text-[11px] text-slate-500">{{ row.ip }} · {{ row.at }}</span>
                </li>
            </ul>
            <p v-if="failures.length === 0" class="py-4 text-[12.5px] text-slate-500">No failed sign-in was recorded.</p>
        </PanelSection>
    </AppLayout>
</template>
