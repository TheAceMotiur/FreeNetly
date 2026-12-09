<script setup lang="ts">
import { router, useForm } from '@inertiajs/vue3';
import { computed } from 'vue';
import FormField from '@/components/ui/FormField.vue';
import Icon from '@/components/ui/Icon.vue';
import PanelSection from '@/components/ui/PanelSection.vue';
import UsageMeter from '@/components/ui/UsageMeter.vue';
import AppLayout from '@/layouts/AppLayout.vue';
import type {
    AccountUser,
    LimitSummary,
    LoginRow,
    RecentActionRow,
    SessionRow,
    UsagePoint,
} from '@/types/panel';

const props = defineProps<{
    account: AccountUser & { planName?: string | null };
    limits: Record<string, LimitSummary>;
    logins: LoginRow[];
    activity: RecentActionRow[];
    sessions: SessionRow[];
    twoFactor: {
        enabled: boolean;
        pending: boolean;
        setup: { secret: string; uri: string; recovery_codes: string[] } | null;
        recoveryCount: number;
    };
    usageHistory: UsagePoint[];
}>();

const inputClass =
    'w-full rounded-lg border border-slate-300 bg-white px-3 py-2 text-[13px] text-slate-900 shadow-sm outline-none transition placeholder:text-slate-400 focus:border-[#2a87ba] focus:ring-2 focus:ring-[#2a87ba]/20';

const form = useForm({
    name: props.account.name,
    email: props.account.email,
    current_password: '',
    password: '',
    password_confirmation: '',
});

function save(): void {
    form.put('/account', {
        preserveScroll: true,
        onSuccess: () => form.reset('current_password', 'password', 'password_confirmation'),
    });
}

function meter(label: string, key: string, unit: 'count' | 'mb'): { label: string; value: string; percent: number } {
    const row = props.limits[key] ?? { used: 0, limit: 0 };
    const value = unit === 'mb' ? `${row.used} / ${row.limit} MB` : `${row.used} / ${row.limit}`;

    return {
        label,
        value,
        percent: row.percent ?? (row.limit > 0 ? (row.used / row.limit) * 100 : 0),
    };
}

const meters = computed(() => [
    meter('Websites', 'websites', 'count'),
    meter('Databases', 'databases', 'count'),
    meter('Mailboxes', 'mailboxes', 'count'),
    meter('FTP accounts', 'ftp_accounts', 'count'),
    meter('Disk use', 'disk_mb', 'mb'),
]);

const full = computed(() => Object.values(props.limits).filter((row) => (row.state ?? '') === 'full').length);

function endOtherSessions(): void {
    if (!window.confirm('Sign out every other browser that uses this account?')) {
        return;
    }

    router.post('/account/sessions', {}, { preserveScroll: true });
}

const codeForm = useForm({ code: '' });
const disableForm = useForm({ password: '' });

function startTwoFactor(): void {
    router.post('/account/two-factor', {}, { preserveScroll: true });
}

function confirmTwoFactor(): void {
    codeForm.post('/account/two-factor/confirm', {
        preserveScroll: true,
        onSuccess: () => codeForm.reset(),
    });
}

function disableTwoFactor(): void {
    if (!window.confirm('Turn off two-factor sign-in for this account?')) {
        return;
    }

    disableForm.delete('/account/two-factor', {
        preserveScroll: true,
        onSuccess: () => disableForm.reset(),
    });
}
</script>

<template>
    <AppLayout title="Your account" subtitle="Your details, your limits, your sessions and your password.">
        <div
            v-if="full > 0"
            class="mb-4 flex items-start gap-2 rounded border border-rose-200 bg-rose-50 px-3 py-2 text-[12.5px] text-rose-800"
        >
            <Icon name="alert" :size="15" class="mt-0.5" />
            <p>
                {{ full }} of your limits {{ full === 1 ? 'is' : 'are' }} full. New items of that
                kind are blocked until you remove something or the administrator raises the limit.
            </p>
        </div>

        <div class="grid items-start gap-4 lg:grid-cols-[minmax(0,1fr)_360px]">
            <div class="space-y-4">
                <PanelSection title="Account details">
                    <form class="space-y-4" @submit.prevent="save">
                        <div class="grid gap-4 sm:grid-cols-2">
                            <FormField label="Name" :error="form.errors.name">
                                <input v-model="form.name" type="text" :class="inputClass" autocomplete="name" />
                            </FormField>
                            <FormField label="E-mail" :error="form.errors.email">
                                <input v-model="form.email" type="email" :class="inputClass" autocomplete="email" />
                            </FormField>
                        </div>

                        <div class="rounded-md border border-[#d8e0e7] bg-[#fbfcfd] p-3.5">
                            <p class="mb-3 text-[12px] font-semibold text-slate-700">Change password</p>
                            <div class="grid gap-4 sm:grid-cols-3">
                                <FormField label="Current" :error="form.errors.current_password">
                                    <input
                                        v-model="form.current_password"
                                        type="password"
                                        :class="inputClass"
                                        autocomplete="current-password"
                                    />
                                </FormField>
                                <FormField label="New" :error="form.errors.password">
                                    <input
                                        v-model="form.password"
                                        type="password"
                                        :class="inputClass"
                                        autocomplete="new-password"
                                    />
                                </FormField>
                                <FormField label="Repeat new">
                                    <input
                                        v-model="form.password_confirmation"
                                        type="password"
                                        :class="inputClass"
                                        autocomplete="new-password"
                                    />
                                </FormField>
                            </div>
                            <p class="mt-2 text-[11px] text-slate-500">
                                Leave the password fields empty to keep the current password.
                            </p>
                        </div>

                        <div class="flex justify-end">
                            <button
                                type="submit"
                                :disabled="form.processing"
                                class="rounded border border-[#1d6f9d] bg-gradient-to-b from-[#3d9ccd] to-[#2a87ba] px-3.5 py-2 text-[12.5px] font-semibold text-white shadow-sm transition hover:from-[#46a6d7] hover:to-[#2f91c5] disabled:opacity-60"
                            >
                                Save changes
                            </button>
                        </div>
                    </form>
                </PanelSection>

                <PanelSection title="Two-factor sign-in">
                    <div v-if="twoFactor.enabled" class="space-y-3 text-[12.5px] text-slate-600">
                        <p>
                            Two-factor sign-in is <strong class="text-emerald-700">on</strong>.
                            {{ twoFactor.recoveryCount }} recovery code(s) remain.
                        </p>
                        <form class="flex flex-wrap items-end gap-2" @submit.prevent="disableTwoFactor">
                            <FormField label="Password" :error="disableForm.errors.password">
                                <input v-model="disableForm.password" type="password" :class="inputClass" autocomplete="current-password" />
                            </FormField>
                            <button
                                type="submit"
                                :disabled="disableForm.processing"
                                class="rounded border border-rose-300 bg-white px-3 py-2 text-[12px] font-medium text-rose-600 transition hover:bg-rose-50 disabled:opacity-60"
                            >
                                Turn off
                            </button>
                        </form>
                    </div>

                    <div v-else class="space-y-4 text-[12.5px] text-slate-600">
                        <p>
                            Add a second step to sign-in with an authenticator app. The password is
                            still needed; the app supplies a six-digit code.
                        </p>

                        <div v-if="twoFactor.setup" class="space-y-3 rounded border border-slate-200 bg-[#fbfcfd] p-3">
                            <p class="text-[12px] font-semibold text-slate-700">1. Add this secret to your app</p>
                            <code class="block rounded bg-white px-2.5 py-2 font-mono text-[12px] break-all text-slate-800 ring-1 ring-slate-200">
                                {{ twoFactor.setup.secret }}
                            </code>
                            <p class="font-mono text-[10.5px] break-all text-slate-500">{{ twoFactor.setup.uri }}</p>

                            <p class="text-[12px] font-semibold text-slate-700">2. Save these recovery codes</p>
                            <div class="grid gap-1 font-mono text-[11.5px] text-slate-700 sm:grid-cols-2">
                                <span v-for="code in twoFactor.setup.recovery_codes" :key="code">{{ code }}</span>
                            </div>

                            <form class="flex flex-wrap items-end gap-2" @submit.prevent="confirmTwoFactor">
                                <FormField label="Six-digit code" :error="codeForm.errors.code">
                                    <input v-model="codeForm.code" type="text" inputmode="numeric" :class="inputClass" placeholder="000000" />
                                </FormField>
                                <button
                                    type="submit"
                                    :disabled="codeForm.processing"
                                    class="rounded border border-[#1d6f9d] bg-gradient-to-b from-[#3d9ccd] to-[#2a87ba] px-3 py-2 text-[12px] font-semibold text-white disabled:opacity-60"
                                >
                                    Turn on
                                </button>
                            </form>
                        </div>

                        <button
                            v-else
                            type="button"
                            class="rounded border border-[#1d6f9d] bg-gradient-to-b from-[#3d9ccd] to-[#2a87ba] px-3 py-2 text-[12px] font-semibold text-white"
                            @click="startTwoFactor"
                        >
                            Set up two-factor
                        </button>
                    </div>
                </PanelSection>

                <PanelSection title="Your recent changes" :badge="`${activity.length} entries`">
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
                        Nothing yet. Your changes appear here as you use the panel.
                    </p>
                </PanelSection>

                <PanelSection title="Sign-in history" :badge="`${logins.length}`">
                    <ul v-if="logins.length > 0" class="divide-y divide-[#eef1f4] text-[12px]">
                        <li
                            v-for="login in logins"
                            :key="login.id"
                            class="flex flex-wrap items-center justify-between gap-2 py-2 first:pt-0 last:pb-0"
                        >
                            <div>
                                <p class="font-medium text-slate-700">{{ login.browser }}</p>
                                <p class="text-[11px] text-slate-500">
                                    {{ login.ip ?? 'No address' }} · {{ login.at }}
                                </p>
                            </div>
                            <span
                                class="rounded px-1.5 py-0.5 text-[10.5px] font-medium"
                                :class="login.successful ? 'bg-emerald-50 text-emerald-700' : 'bg-rose-50 text-rose-700'"
                            >
                                {{ login.successful ? 'Signed in' : 'Failed' }}
                            </span>
                        </li>
                    </ul>
                    <p v-else class="py-3 text-[12px] text-slate-500">No sign-in recorded yet.</p>
                </PanelSection>
            </div>

            <div class="space-y-4">
                <PanelSection title="Profile">
                    <dl class="space-y-2 text-[12.5px]">
                        <div class="flex justify-between gap-2">
                            <dt class="text-slate-500">Role</dt>
                            <dd class="font-medium text-slate-800">{{ account.roleLabel }}</dd>
                        </div>
                        <div class="flex justify-between gap-2">
                            <dt class="text-slate-500">Plan</dt>
                            <dd class="text-slate-700">{{ account.planName ?? 'Server default' }}</dd>
                        </div>
                        <div class="flex justify-between gap-2">
                            <dt class="text-slate-500">Member since</dt>
                            <dd class="text-slate-700">{{ account.createdAt ?? '—' }}</dd>
                        </div>
                        <div class="flex justify-between gap-2">
                            <dt class="text-slate-500">Last sign-in</dt>
                            <dd class="text-slate-700">{{ account.lastLogin ?? 'Not tracked yet' }}</dd>
                        </div>
                    </dl>
                </PanelSection>

                <PanelSection title="Your limits">
                    <div class="space-y-3.5">
                        <UsageMeter
                            v-for="item in meters"
                            :key="item.label"
                            :label="item.label"
                            :value="item.value"
                            :percent="item.percent"
                        />
                    </div>
                    <p class="mt-3 text-[11px] text-slate-500">
                        An amber bar means 80% or more is used. A red bar means the limit is full.
                        Ask the administrator to raise a limit.
                    </p>
                </PanelSection>

                <PanelSection title="Usage, last 14 days" :badge="`${usageHistory.length} days`">
                    <table v-if="usageHistory.length > 0" class="w-full text-left text-[12px]">
                        <thead class="text-[10.5px] tracking-wide text-slate-500 uppercase">
                            <tr>
                                <th class="py-1 font-semibold">Day</th>
                                <th class="py-1 font-semibold">Visits</th>
                                <th class="py-1 text-right font-semibold">Bandwidth</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-[#eef1f4]">
                            <tr v-for="point in usageHistory" :key="point.captured_on">
                                <td class="py-1.5 font-mono text-[11px] text-slate-500">{{ point.captured_on }}</td>
                                <td class="py-1.5 text-slate-700">{{ point.visits }}</td>
                                <td class="py-1.5 text-right text-slate-700">{{ point.bandwidth_mb }} MB</td>
                            </tr>
                        </tbody>
                    </table>
                    <p v-else class="text-[12px] text-slate-500">
                        No usage row yet. The scheduler reads the access logs each night.
                    </p>
                </PanelSection>

                <PanelSection title="Other sessions" :badge="`${sessions.length}`">
                    <ul v-if="sessions.length > 0" class="divide-y divide-[#eef1f4] text-[12px]">
                        <li v-for="session in sessions" :key="session.id" class="py-2 first:pt-0 last:pb-0">
                            <p class="font-medium text-slate-700">{{ session.browser }}</p>
                            <p class="text-[11px] text-slate-500">
                                {{ session.ip ?? 'No address' }} · seen {{ session.lastSeen }}
                            </p>
                        </li>
                    </ul>
                    <p v-else class="py-2 text-[12px] text-slate-500">
                        No other browser is signed in.
                    </p>
                    <button
                        type="button"
                        class="mt-1 rounded border border-rose-200 bg-white px-2.5 py-1 text-[11.5px] font-medium text-rose-600 transition hover:bg-rose-50"
                        @click="endOtherSessions"
                    >
                        Sign out other sessions
                    </button>
                </PanelSection>
            </div>
        </div>
    </AppLayout>
</template>
