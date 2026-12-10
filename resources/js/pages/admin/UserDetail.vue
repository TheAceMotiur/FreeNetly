<script setup lang="ts">
import { Link, router } from '@inertiajs/vue3';
import { computed } from 'vue';
import Icon from '@/components/ui/Icon.vue';
import PanelSection from '@/components/ui/PanelSection.vue';
import StatusBadge from '@/components/ui/StatusBadge.vue';
import UsageMeter from '@/components/ui/UsageMeter.vue';
import AppLayout from '@/layouts/AppLayout.vue';
import type {
    AccountResourceRow,
    LimitSummary,
    LoginRow,
    RecentActionRow,
    SessionRow,
    UserRow,
} from '@/types/panel';

const props = defineProps<{
    account: UserRow & {
        planId: number | null;
        planName: string | null;
        lastLogin: string | null;
        lastLoginAgo: string | null;
        createdAt: string | null;
    };
    limits: Record<string, LimitSummary>;
    resources: {
        websites: AccountResourceRow[];
        databases: AccountResourceRow[];
        mailboxes: AccountResourceRow[];
        ftp: AccountResourceRow[];
    };
    activity: RecentActionRow[];
    logins: LoginRow[];
    sessions: SessionRow[];
    selfId: number;
    isSelf: boolean;
    isLastAdmin: boolean;
    twoFactor: boolean;
}>();

const meters = computed(() => {
    const rows: Array<{ label: string; key: string; unit: 'count' | 'mb' }> = [
        { label: 'Websites', key: 'websites', unit: 'count' },
        { label: 'Databases', key: 'databases', unit: 'count' },
        { label: 'Mailboxes', key: 'mailboxes', unit: 'count' },
        { label: 'FTP accounts', key: 'ftp_accounts', unit: 'count' },
        { label: 'Disk use', key: 'disk_mb', unit: 'mb' },
    ];

    return rows.map((row) => {
        const entry = props.limits[row.key] ?? { used: 0, limit: 0 };
        const value =
            row.unit === 'mb'
                ? `${entry.used} / ${entry.limit} MB`
                : `${entry.used} / ${entry.limit}`;

        return {
            label: row.label,
            value,
            percent: entry.percent ?? (entry.limit > 0 ? (entry.used / entry.limit) * 100 : 0),
        };
    });
});

const resourceGroups = computed(() => [
    { title: 'Websites', rows: props.resources.websites },
    { title: 'Databases', rows: props.resources.databases },
    { title: 'Mailboxes', rows: props.resources.mailboxes },
    { title: 'FTP accounts', rows: props.resources.ftp },
]);

function toggleStatus(): void {
    const verb = props.account.suspended ? 'Reactivate' : 'Suspend';

    if (!window.confirm(`${verb} ${props.account.email}?`)) {
        return;
    }

    router.post(`/admin/users/${props.account.id}/status`, {}, { preserveScroll: true });
}

function impersonate(): void {
    if (!window.confirm(`Work as ${props.account.email} until you press "Return to my account"?`)) {
        return;
    }

    router.post(`/admin/users/${props.account.id}/impersonate`);
}

function endSessions(): void {
    if (!window.confirm(`Sign ${props.account.email} out of every browser?`)) {
        return;
    }

    router.post(`/admin/users/${props.account.id}/sessions`, {}, { preserveScroll: true });
}

function resetPassword(): void {
    if (!window.confirm(`Give ${props.account.email} a new temporary password?`)) {
        return;
    }

    router.post(`/admin/users/${props.account.id}/password`, {}, { preserveScroll: true });
}

function resetTwoFactor(): void {
    if (!window.confirm(`Turn off two-factor sign-in for ${props.account.email} and end their browser sessions?`)) {
        return;
    }

    router.post(`/admin/users/${props.account.id}/two-factor`, {}, { preserveScroll: true });
}
</script>

<template>
    <AppLayout
        :title="account.name"
        :subtitle="`${account.email} · ${account.roleLabel}${account.planName ? ` · ${account.planName} plan` : ''}`"
    >
        <template #actions>
            <Link
                href="/admin/users"
                class="inline-flex items-center gap-1.5 rounded border border-[#c2ccd5] bg-white px-3 py-1.5 text-[12px] font-semibold text-slate-700 shadow-sm transition hover:border-[#9fb1c0] hover:text-[#156c9b]"
            >
                <Icon name="arrow" :size="14" class="rotate-180" />
                All accounts
            </Link>
            <a
                :href="`/admin/users/${account.id}/export`"
                class="inline-flex items-center gap-1.5 rounded border border-[#c2ccd5] bg-white px-3 py-1.5 text-[12px] font-semibold text-slate-700 shadow-sm transition hover:border-[#9fb1c0] hover:text-[#156c9b]"
            >
                <Icon name="download" :size="14" />
                Export bundle
            </a>
            <Link
                :href="`/admin/users/${account.id}/invite`"
                class="inline-flex items-center gap-1.5 rounded border border-[#c2ccd5] bg-white px-3 py-1.5 text-[12px] font-semibold text-slate-700 shadow-sm transition hover:border-[#9fb1c0] hover:text-[#156c9b]"
            >
                <Icon name="key" :size="14" />
                Invite link
            </Link>
            <button
                v-if="!isSelf"
                type="button"
                class="inline-flex items-center gap-1.5 rounded border border-[#c2ccd5] bg-white px-3 py-1.5 text-[12px] font-semibold text-slate-700 shadow-sm transition hover:border-[#9fb1c0] hover:text-[#156c9b]"
                @click="impersonate"
            >
                <Icon name="users" :size="14" />
                Work as this account
            </button>
            <button
                v-if="!isSelf"
                type="button"
                class="inline-flex items-center gap-1.5 rounded border px-3 py-1.5 text-[12px] font-semibold shadow-sm transition"
                :class="
                    account.suspended
                        ? 'border-emerald-300 bg-white text-emerald-700 hover:bg-emerald-50'
                        : 'border-amber-300 bg-white text-amber-700 hover:bg-amber-50'
                "
                :disabled="isLastAdmin && !account.suspended"
                @click="toggleStatus"
            >
                <Icon :name="account.suspended ? 'check' : 'lock'" :size="14" />
                {{ account.suspended ? 'Reactivate' : 'Suspend' }}
            </button>
        </template>

        <div class="grid items-start gap-4 xl:grid-cols-[minmax(0,1fr)_360px]">
            <div class="space-y-4">
                <PanelSection title="Usage against limits">
                    <div class="grid gap-x-6 gap-y-4 sm:grid-cols-2">
                        <UsageMeter
                            v-for="meter in meters"
                            :key="meter.label"
                            :label="meter.label"
                            :value="meter.value"
                            :percent="meter.percent"
                        />
                    </div>
                    <p class="mt-3 text-[11px] text-slate-500">
                        Disk use counts the real size of this account's website folders plus its
                        database sizes. A folder that is not on this machine counts as zero.
                    </p>
                </PanelSection>

                <div class="grid gap-4 sm:grid-cols-2">
                    <PanelSection
                        v-for="group in resourceGroups"
                        :key="group.title"
                        :title="group.title"
                        :badge="`${group.rows.length}`"
                    >
                        <ul v-if="group.rows.length > 0" class="divide-y divide-[#eef1f4] text-[12.5px]">
                            <li
                                v-for="row in group.rows"
                                :key="row.id"
                                class="flex items-center justify-between gap-2 py-2 first:pt-0 last:pb-0"
                            >
                                <span class="truncate font-medium text-slate-700">{{ row.name }}</span>
                                <span class="shrink-0 text-[11px] text-slate-500">{{ row.detail }}</span>
                            </li>
                        </ul>
                        <p v-else class="py-3 text-[12px] text-slate-500">Nothing yet.</p>
                    </PanelSection>
                </div>

                <PanelSection title="Recent changes" :badge="`${activity.length} entries`">
                    <ul v-if="activity.length > 0" class="divide-y divide-[#eef1f4] text-[12.5px]">
                        <li
                            v-for="entry in activity"
                            :key="entry.id"
                            class="flex flex-wrap items-center justify-between gap-2 py-2 first:pt-0 last:pb-0"
                        >
                            <span class="text-slate-700">{{ entry.description }}</span>
                            <span class="font-mono text-[11px] text-slate-400">
                                {{ entry.action }} · {{ entry.timeAgo }}
                            </span>
                        </li>
                    </ul>
                    <p v-else class="py-3 text-[12px] text-slate-500">
                        Nothing recorded for this account yet.
                    </p>
                </PanelSection>
            </div>

            <div class="space-y-4">
                <PanelSection title="Profile">
                    <dl class="space-y-2 text-[12.5px]">
                        <div class="flex justify-between gap-2">
                            <dt class="text-slate-500">Access</dt>
                            <dd>
                                <StatusBadge
                                    :status="account.suspended ? 'suspended' : 'active'"
                                    :label="account.suspended ? 'Suspended' : 'Active'"
                                />
                            </dd>
                        </div>
                        <div class="flex justify-between gap-2">
                            <dt class="text-slate-500">Role</dt>
                            <dd class="font-medium text-slate-800">{{ account.roleLabel }}</dd>
                        </div>
                        <div class="flex justify-between gap-2">
                            <dt class="text-slate-500">Plan</dt>
                            <dd class="text-slate-700">{{ account.planName ?? 'No plan' }}</dd>
                        </div>
                        <div class="flex justify-between gap-2">
                            <dt class="text-slate-500">Created</dt>
                            <dd class="text-slate-700">{{ account.createdAt ?? '—' }}</dd>
                        </div>
                        <div class="flex justify-between gap-2">
                            <dt class="text-slate-500">Last sign-in</dt>
                            <dd class="text-right text-slate-700">
                                {{ account.lastLogin ?? 'Never' }}
                                <span v-if="account.lastLoginAgo" class="block text-[11px] text-slate-400">
                                    {{ account.lastLoginAgo }}
                                </span>
                            </dd>
                        </div>
                    </dl>

                    <div class="mt-3 flex flex-wrap gap-2">
                        <button
                            type="button"
                            class="rounded border border-[#c2ccd5] bg-white px-2.5 py-1 text-[11.5px] font-medium text-slate-600 transition hover:border-[#9fb1c0] hover:text-[#156c9b]"
                            @click="resetPassword"
                        >
                            New temporary password
                        </button>
                        <button
                            v-if="twoFactor"
                            type="button"
                            class="rounded border border-rose-200 bg-white px-2.5 py-1 text-[11.5px] font-medium text-rose-600 transition hover:bg-rose-50"
                            @click="resetTwoFactor"
                        >
                            Reset two-factor
                        </button>
                    </div>
                </PanelSection>

                <PanelSection title="Sign-in history" :badge="`${logins.length}`">
                    <ul v-if="logins.length > 0" class="divide-y divide-[#eef1f4] text-[12px]">
                        <li v-for="login in logins" :key="login.id" class="py-2 first:pt-0 last:pb-0">
                            <div class="flex items-center justify-between gap-2">
                                <span class="font-medium text-slate-700">{{ login.browser }}</span>
                                <span
                                    class="rounded px-1.5 py-0.5 text-[10.5px] font-medium"
                                    :class="login.successful ? 'bg-emerald-50 text-emerald-700' : 'bg-rose-50 text-rose-700'"
                                >
                                    {{ login.successful ? 'Signed in' : 'Failed' }}
                                </span>
                            </div>
                            <p class="text-[11px] text-slate-500">
                                {{ login.ip ?? 'No address' }} · {{ login.at }}
                            </p>
                        </li>
                    </ul>
                    <p v-else class="py-3 text-[12px] text-slate-500">No sign-in recorded yet.</p>
                </PanelSection>

                <PanelSection title="Open sessions" :badge="`${sessions.length}`">
                    <ul v-if="sessions.length > 0" class="divide-y divide-[#eef1f4] text-[12px]">
                        <li v-for="session in sessions" :key="session.id" class="py-2 first:pt-0 last:pb-0">
                            <p class="font-medium text-slate-700">{{ session.browser }}</p>
                            <p class="text-[11px] text-slate-500">
                                {{ session.ip ?? 'No address' }} · seen {{ session.lastSeen }}
                            </p>
                        </li>
                    </ul>
                    <p v-else class="py-3 text-[12px] text-slate-500">
                        No open browser session, or the panel does not store sessions in the database.
                    </p>
                    <button
                        type="button"
                        class="mt-2 rounded border border-rose-200 bg-white px-2.5 py-1 text-[11.5px] font-medium text-rose-600 transition hover:bg-rose-50"
                        @click="endSessions"
                    >
                        End every session
                    </button>
                </PanelSection>
            </div>
        </div>
    </AppLayout>
</template>
