<script setup lang="ts">
import { Link, router, useForm } from '@inertiajs/vue3';
import { computed, ref } from 'vue';
import FormField from '@/components/ui/FormField.vue';
import Icon from '@/components/ui/Icon.vue';
import Modal from '@/components/ui/Modal.vue';
import PanelSection from '@/components/ui/PanelSection.vue';
import StatusBadge from '@/components/ui/StatusBadge.vue';
import AppLayout from '@/layouts/AppLayout.vue';
import type {
    AccountOption,
    LimitForm,
    Pagination,
    PlanOption,
    UserRoleKey,
    UserRow,
} from '@/types/panel';

const props = defineProps<{
    users: UserRow[];
    filters: { q: string; role: string; status: string; sort: string; direction: string };
    pagination: Pagination;
    plans: PlanOption[];
    resellers: AccountOption[];
    servers: Array<{ id: number; name: string; hostname: string; isDefault: boolean; accounts: number; maxAccounts: number | null }>;
    defaults: {
        websites: number;
        databases: number;
        mailboxes: number;
        ftp_accounts: number;
        disk_mb: number;
    };
    summary: {
        users: number;
        admins: number;
        resellers: number;
        suspended: number;
        plans: number;
    };
    selfId: number;
}>();

interface AccountForm {
    name: string;
    email: string;
    password: string;
    role: UserRoleKey;
    plan_id: string;
    parent_id: string;
    server_id: string;
    max_accounts: string;
    suspended: boolean;
    limits: LimitForm;
}

const inputClass =
    'w-full rounded-lg border border-slate-300 bg-white px-3 py-2 text-[13px] text-slate-900 shadow-sm outline-none transition placeholder:text-slate-400 focus:border-[#2a87ba] focus:ring-2 focus:ring-[#2a87ba]/20';

const filterClass =
    'rounded border border-[#d8e0e7] bg-[#fbfcfd] px-2.5 py-1.5 text-[12px] text-slate-700 outline-none focus:border-[#2a87ba] focus:bg-white';

const modalOpen = ref(false);
const editing = ref<UserRow | null>(null);

const q = ref(props.filters.q);
const role = ref(props.filters.role);
const status = ref(props.filters.status);
const sort = ref(props.filters.sort);

const selected = ref<number[]>([]);

const allSelected = computed(
    () => props.users.length > 0 && props.users.every((user) => selected.value.includes(user.id)),
);

function query(): Record<string, string> {
    const values: Record<string, string> = {};

    if (q.value.trim() !== '') {
        values.q = q.value.trim();
    }

    if (role.value !== '') {
        values.role = role.value;
    }

    if (status.value !== '') {
        values.status = status.value;
    }

    if (sort.value !== 'name') {
        values.sort = sort.value;
    }

    return values;
}

function apply(): void {
    router.get('/admin/users', query(), {
        preserveState: true,
        preserveScroll: true,
        replace: true,
    });
}

function reset(): void {
    q.value = '';
    role.value = '';
    status.value = '';
    sort.value = 'name';
    apply();
}

function visitPage(page: number): void {
    router.get('/admin/users', { ...query(), page: String(page) }, {
        preserveState: true,
        preserveScroll: true,
        replace: true,
    });
}

function blank(): AccountForm {
    return {
        name: '',
        email: '',
        password: '',
        role: 'user',
        plan_id: '',
        parent_id: '',
        server_id: '',
        max_accounts: '',
        suspended: false,
        limits: {
            websites: '',
            databases: '',
            mailboxes: '',
            ftp_accounts: '',
            disk_mb: '',
        },
    };
}

const form = useForm<AccountForm>(blank());

function openCreate(): void {
    editing.value = null;
    form.clearErrors();
    form.defaults(blank());
    form.reset();
    modalOpen.value = true;
}

function openEdit(user: UserRow): void {
    editing.value = user;
    form.clearErrors();
    form.defaults({
        name: user.name,
        email: user.email,
        password: '',
        role: user.role,
        plan_id: user.planId ? String(user.planId) : '',
        parent_id: user.parentId ? String(user.parentId) : '',
        server_id: '',
        max_accounts: user.maxAccounts ? String(user.maxAccounts) : '',
        suspended: user.suspended,
        limits: {
            websites: String(user.limits.websites),
            databases: String(user.limits.databases),
            mailboxes: String(user.limits.mailboxes),
            ftp_accounts: String(user.limits.ftp_accounts),
            disk_mb: String(user.limits.disk_mb),
        },
    });
    form.reset();
    modalOpen.value = true;
}

/**
 * A plan fills the limit fields. The administrator can still change one value
 * after choosing it.
 */
function applyPlan(): void {
    const plan = props.plans.find((item) => String(item.id) === form.plan_id);

    if (!plan) {
        return;
    }

    form.limits = {
        websites: plan.limits.websites === null ? '' : String(plan.limits.websites),
        databases: plan.limits.databases === null ? '' : String(plan.limits.databases),
        mailboxes: plan.limits.mailboxes === null ? '' : String(plan.limits.mailboxes),
        ftp_accounts: plan.limits.ftp_accounts === null ? '' : String(plan.limits.ftp_accounts),
        disk_mb: plan.limits.disk_mb === null ? '' : String(plan.limits.disk_mb),
    };
}

function submit(): void {
    const options = {
        preserveScroll: true,
        onSuccess: () => (modalOpen.value = false),
    };

    if (editing.value) {
        form.put(`/admin/users/${editing.value.id}`, options);
    } else {
        form.post('/admin/users', options);
    }
}

function toggleAll(): void {
    selected.value = allSelected.value ? [] : props.users.map((user) => user.id);
}

function toggleStatus(user: UserRow): void {
    const verb = user.suspended ? 'Reactivate' : 'Suspend';

    if (!window.confirm(`${verb} ${user.email}?`)) {
        return;
    }

    router.post(`/admin/users/${user.id}/status`, {}, { preserveScroll: true });
}

function impersonate(user: UserRow): void {
    if (!window.confirm(`Work as ${user.email} until you press "Return to my account"?`)) {
        return;
    }

    router.post(`/admin/users/${user.id}/impersonate`);
}

function bulk(action: 'suspend' | 'activate'): void {
    if (selected.value.length === 0) {
        return;
    }

    const verb = action === 'suspend' ? 'Suspend' : 'Reactivate';

    if (!window.confirm(`${verb} ${selected.value.length} account(s)?`)) {
        return;
    }

    router.post(
        '/admin/users/bulk',
        { action, ids: selected.value },
        { preserveScroll: true, onSuccess: () => (selected.value = []) },
    );
}

function remove(user: UserRow): void {
    if (!window.confirm(`Delete the account ${user.email}?`)) {
        return;
    }

    router.delete(`/admin/users/${user.id}`, { preserveScroll: true });
}

function owns(user: UserRow): string {
    return [
        `${user.counts.websites} sites`,
        `${user.counts.databases} DB`,
        `${user.counts.mailboxes} mail`,
        `${user.counts.ftpAccounts} FTP`,
    ].join(' · ');
}

function importBundle(event: Event): void {
    const input = event.target as HTMLInputElement;
    const file = input.files?.[0];

    if (!file) {
        return;
    }

    if (!window.confirm(`Import the account bundle ${file.name}?`)) {
        input.value = '';

        return;
    }

    router.post(
        '/admin/users/import',
        { bundle: file },
        {
            forceFormData: true,
            preserveScroll: true,
            onFinish: () => {
                input.value = '';
            },
        },
    );
}

function caps(user: UserRow): string {
    return [
        `${user.limits.websites} sites`,
        `${user.limits.databases} DB`,
        `${user.limits.mailboxes} mail`,
        `${user.limits.ftp_accounts} FTP`,
    ].join(' · ');
}
</script>

<template>
    <AppLayout
        title="Accounts"
        subtitle="Create accounts, set their plan and limits, look inside one account, and stop or start their access."
    >
        <template #actions>
            <label
                class="inline-flex cursor-pointer items-center gap-1.5 rounded border border-[#c2ccd5] bg-white px-3 py-1.5 text-[12px] font-semibold text-slate-700 shadow-sm transition hover:border-[#9fb1c0] hover:text-[#156c9b]"
            >
                <Icon name="upload" :size="14" />
                Import bundle
                <input type="file" accept=".zip" class="hidden" @change="importBundle" />
            </label>
            <button
                type="button"
                class="inline-flex items-center gap-1.5 rounded border border-[#1d6f9d] bg-gradient-to-b from-[#3d9ccd] to-[#2a87ba] px-3 py-1.5 text-[12px] font-semibold text-white shadow-sm transition hover:from-[#46a6d7] hover:to-[#2f91c5]"
                @click="openCreate"
            >
                <Icon name="plus" :size="14" />
                New account
            </button>
        </template>

        <div class="mb-4 grid gap-3 sm:grid-cols-5">
            <div class="rounded-md border border-[#c9d4de] bg-white px-4 py-3 shadow-[0_1px_2px_rgba(15,40,60,0.06)]">
                <p class="text-[11px] tracking-wide text-slate-500 uppercase">Accounts</p>
                <p class="mt-1 text-[20px] font-semibold text-[#1d3d52]">{{ summary.users }}</p>
            </div>
            <div class="rounded-md border border-[#c9d4de] bg-white px-4 py-3 shadow-[0_1px_2px_rgba(15,40,60,0.06)]">
                <p class="text-[11px] tracking-wide text-slate-500 uppercase">Administrators</p>
                <p class="mt-1 text-[20px] font-semibold text-[#1d3d52]">{{ summary.admins }}</p>
            </div>
            <div class="rounded-md border border-[#c9d4de] bg-white px-4 py-3 shadow-[0_1px_2px_rgba(15,40,60,0.06)]">
                <p class="text-[11px] tracking-wide text-slate-500 uppercase">Suspended</p>
                <p class="mt-1 text-[20px] font-semibold text-[#1d3d52]">{{ summary.suspended }}</p>
            </div>
            <div class="rounded-md border border-[#c9d4de] bg-white px-4 py-3 shadow-[0_1px_2px_rgba(15,40,60,0.06)]">
                <p class="text-[11px] tracking-wide text-slate-500 uppercase">Plans</p>
                <p class="mt-1 text-[20px] font-semibold text-[#1d3d52]">{{ summary.plans }}</p>
            </div>
            <div class="rounded-md border border-[#c9d4de] bg-white px-4 py-3 shadow-[0_1px_2px_rgba(15,40,60,0.06)]">
                <p class="text-[11px] tracking-wide text-slate-500 uppercase">Resellers</p>
                <p class="mt-1 text-[20px] font-semibold text-[#1d3d52]">{{ summary.resellers }}</p>
            </div>
        </div>

        <PanelSection title="All accounts" :badge="`${pagination.total} total`">
            <form class="mb-3 flex flex-wrap items-end gap-2" @submit.prevent="apply">
                <label class="flex min-w-[180px] flex-1 flex-col gap-1">
                    <span class="text-[11px] font-medium text-slate-500">Search</span>
                    <input v-model="q" type="search" :class="filterClass" placeholder="Name or e-mail" />
                </label>
                <label class="flex flex-col gap-1">
                    <span class="text-[11px] font-medium text-slate-500">Role</span>
                    <select v-model="role" :class="filterClass" @change="apply">
                        <option value="">All roles</option>
                        <option value="admin">Administrator</option>
                        <option value="reseller">Reseller</option>
                        <option value="user">Account</option>
                    </select>
                </label>
                <label class="flex flex-col gap-1">
                    <span class="text-[11px] font-medium text-slate-500">Access</span>
                    <select v-model="status" :class="filterClass" @change="apply">
                        <option value="">All</option>
                        <option value="active">Active</option>
                        <option value="suspended">Suspended</option>
                    </select>
                </label>
                <label class="flex flex-col gap-1">
                    <span class="text-[11px] font-medium text-slate-500">Sort</span>
                    <select v-model="sort" :class="filterClass" @change="apply">
                        <option value="name">Name</option>
                        <option value="email">E-mail</option>
                        <option value="created_at">Newest</option>
                        <option value="last_login_at">Last sign-in</option>
                        <option value="websites_count">Most sites</option>
                    </select>
                </label>
                <button
                    type="submit"
                    class="rounded border border-[#1d6f9d] bg-gradient-to-b from-[#3d9ccd] to-[#2a87ba] px-3 py-1.5 text-[12px] font-semibold text-white shadow-sm transition hover:from-[#46a6d7] hover:to-[#2f91c5]"
                >
                    Filter
                </button>
                <button
                    type="button"
                    class="rounded border border-slate-300 px-3 py-1.5 text-[12px] font-medium text-slate-600 transition hover:bg-slate-50"
                    @click="reset"
                >
                    Reset
                </button>
            </form>

            <div
                v-if="selected.length > 0"
                class="mb-3 flex flex-wrap items-center gap-2 rounded border border-[#bcd9ea] bg-[#eef8fe] px-3 py-2 text-[12px] text-[#156c9b]"
            >
                <span class="font-medium">{{ selected.length }} selected</span>
                <button
                    type="button"
                    class="rounded border border-amber-300 bg-white px-2.5 py-1 font-medium text-amber-700 transition hover:bg-amber-50"
                    @click="bulk('suspend')"
                >
                    Suspend
                </button>
                <button
                    type="button"
                    class="rounded border border-emerald-300 bg-white px-2.5 py-1 font-medium text-emerald-700 transition hover:bg-emerald-50"
                    @click="bulk('activate')"
                >
                    Reactivate
                </button>
                <button
                    type="button"
                    class="ml-auto text-[11.5px] text-slate-500 hover:text-slate-700"
                    @click="selected = []"
                >
                    Clear selection
                </button>
            </div>

            <div class="-mx-4 -my-4 overflow-x-auto">
                <table class="w-full text-left text-[12.5px]">
                    <thead class="border-b border-[#e0e6ec] bg-[#f7f9fb] text-[11px] tracking-wide text-slate-500 uppercase">
                        <tr>
                            <th class="w-8 px-4 py-2">
                                <input
                                    type="checkbox"
                                    class="h-3.5 w-3.5 rounded border-slate-300 text-[#2a87ba]"
                                    :checked="allSelected"
                                    aria-label="Select every account on this page"
                                    @change="toggleAll"
                                />
                            </th>
                            <th class="px-3 py-2 font-semibold">Account</th>
                            <th class="px-3 py-2 font-semibold">Role</th>
                            <th class="px-3 py-2 font-semibold">Access</th>
                            <th class="hidden px-3 py-2 font-semibold lg:table-cell">Owns</th>
                            <th class="hidden px-3 py-2 font-semibold md:table-cell">Limits</th>
                            <th class="px-4 py-2 text-right font-semibold">Actions</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-[#eef1f4]">
                        <tr v-for="user in users" :key="user.id" class="hover:bg-[#f5f9fc]">
                            <td class="px-4 py-2.5">
                                <input
                                    v-model="selected"
                                    type="checkbox"
                                    :value="user.id"
                                    class="h-3.5 w-3.5 rounded border-slate-300 text-[#2a87ba]"
                                    :aria-label="`Select ${user.email}`"
                                />
                            </td>
                            <td class="px-3 py-2.5">
                                <Link
                                    :href="`/admin/users/${user.id}`"
                                    class="font-medium text-[#156c9b] hover:underline"
                                >
                                    {{ user.name }}
                                    <span
                                        v-if="user.id === selfId"
                                        class="ml-1 rounded bg-[#eaf5fc] px-1 py-0.5 text-[10px] text-[#156c9b]"
                                    >
                                        you
                                    </span>
                                </Link>
                                <p class="font-mono text-[11px] text-slate-500">{{ user.email }}</p>
                                <p v-if="user.username" class="font-mono text-[11px] text-slate-500">
                                    {{ user.username }}
                                    <span v-if="user.homeDirectory"> · {{ user.homeDirectory }}</span>
                                </p>
                                <p v-if="user.planName" class="text-[11px] text-slate-400">
                                    Plan: {{ user.planName }}
                                    <span v-if="user.parentName"> · Reseller: {{ user.parentName }}</span>
                                </p>
                                <p v-if="user.role === 'reseller'" class="text-[11px] text-slate-400">
                                    {{ user.clientCount ?? 0 }} clients{{ user.maxAccounts ? ` of ${user.maxAccounts}` : '' }}
                                </p>
                            </td>
                            <td class="px-3 py-2.5">
                                <span
                                    class="rounded px-1.5 py-0.5 text-[11px] font-medium"
                                    :class="
                                        user.role === 'admin'
                                            ? 'bg-indigo-50 text-indigo-700'
                                            : user.role === 'reseller'
                                              ? 'bg-amber-50 text-amber-700'
                                              : 'bg-slate-100 text-slate-600'
                                    "
                                >
                                    {{ user.roleLabel }}
                                </span>
                            </td>
                            <td class="px-3 py-2.5">
                                <StatusBadge
                                    :status="user.suspended ? 'suspended' : 'active'"
                                    :label="user.suspended ? 'Suspended' : 'Active'"
                                />
                            </td>
                            <td class="hidden px-3 py-2.5 text-slate-600 lg:table-cell">{{ owns(user) }}</td>
                            <td class="hidden px-3 py-2.5 text-slate-600 md:table-cell">{{ caps(user) }}</td>
                            <td class="px-4 py-2.5">
                                <div class="flex items-center justify-end gap-1">
                                    <button
                                        type="button"
                                        class="rounded p-1.5 text-slate-400 transition hover:bg-slate-100 hover:text-slate-700"
                                        title="Edit account, plan and limits"
                                        @click="openEdit(user)"
                                    >
                                        <Icon name="pencil" :size="15" />
                                    </button>
                                    <Link
                                        :href="`/admin/users/${user.id}/invite`"
                                        class="rounded p-1.5 text-slate-400 transition hover:bg-slate-100 hover:text-slate-700"
                                        title="One-time password link"
                                    >
                                        <Icon name="key" :size="15" />
                                    </Link>
                                    <button
                                        v-if="user.id !== selfId"
                                        type="button"
                                        class="rounded p-1.5 text-slate-400 transition hover:bg-slate-100 hover:text-slate-700"
                                        title="Work as this account"
                                        @click="impersonate(user)"
                                    >
                                        <Icon name="users" :size="15" />
                                    </button>
                                    <button
                                        type="button"
                                        class="rounded p-1.5 transition"
                                        :class="
                                            user.suspended
                                                ? 'text-emerald-500 hover:bg-emerald-50 hover:text-emerald-700'
                                                : 'text-amber-500 hover:bg-amber-50 hover:text-amber-700'
                                        "
                                        :title="user.suspended ? 'Reactivate access' : 'Suspend access'"
                                        @click="toggleStatus(user)"
                                    >
                                        <Icon :name="user.suspended ? 'check' : 'lock'" :size="15" />
                                    </button>
                                    <button
                                        type="button"
                                        class="rounded p-1.5 text-slate-400 transition hover:bg-rose-50 hover:text-rose-600"
                                        title="Delete account"
                                        @click="remove(user)"
                                    >
                                        <Icon name="trash" :size="15" />
                                    </button>
                                </div>
                            </td>
                        </tr>
                    </tbody>
                </table>

                <p v-if="users.length === 0" class="px-4 py-8 text-center text-[12.5px] text-slate-500">
                    No account matches these filters.
                </p>
            </div>

            <div class="mt-3 flex flex-wrap items-center justify-between gap-2 text-[11.5px] text-slate-500">
                <p>
                    Showing {{ pagination.from ?? 0 }}–{{ pagination.to ?? 0 }} of
                    {{ pagination.total }} accounts.
                </p>
                <div class="flex items-center gap-1.5">
                    <button
                        type="button"
                        class="rounded border border-slate-300 px-2.5 py-1 font-medium text-slate-600 transition hover:bg-slate-50 disabled:opacity-40"
                        :disabled="pagination.page <= 1"
                        @click="visitPage(pagination.page - 1)"
                    >
                        Previous
                    </button>
                    <span>Page {{ pagination.page }} of {{ pagination.lastPage }}</span>
                    <button
                        type="button"
                        class="rounded border border-slate-300 px-2.5 py-1 font-medium text-slate-600 transition hover:bg-slate-50 disabled:opacity-40"
                        :disabled="pagination.page >= pagination.lastPage"
                        @click="visitPage(pagination.page + 1)"
                    >
                        Next
                    </button>
                </div>
            </div>
        </PanelSection>

        <Modal
            :open="modalOpen"
            :title="editing ? `Edit ${editing.name}` : 'New account'"
            :description="
                editing
                    ? 'Change the role, the plan, the access or the limits of this account.'
                    : 'The account can sign in as soon as you save it.'
            "
            wide
            @close="modalOpen = false"
        >
            <form class="space-y-4" @submit.prevent="submit">
                <div class="grid gap-4 sm:grid-cols-2">
                    <FormField label="Name" :error="form.errors.name">
                        <input v-model="form.name" type="text" :class="inputClass" autocomplete="off" />
                    </FormField>
                    <FormField label="E-mail" :error="form.errors.email">
                        <input v-model="form.email" type="email" :class="inputClass" autocomplete="off" />
                    </FormField>
                </div>

                <div class="grid gap-4 sm:grid-cols-2">
                    <FormField label="Role" :error="form.errors.role">
                        <select v-model="form.role" :class="inputClass">
                            <option value="user">Account</option>
                            <option value="reseller">Reseller</option>
                            <option value="admin">Administrator</option>
                        </select>
                    </FormField>
                    <FormField
                        :label="editing ? 'New password' : 'Password'"
                        :error="form.errors.password"
                        hint="8 characters or more"
                    >
                        <input
                            v-model="form.password"
                            type="password"
                            :class="inputClass"
                            autocomplete="new-password"
                            :placeholder="editing ? 'Leave empty to keep it, or use an invite link' : ''"
                        />
                    </FormField>
                </div>

                <div class="grid gap-4 sm:grid-cols-2">
                    <FormField
                        v-if="form.role === 'reseller'"
                        label="Client accounts"
                        :error="form.errors.max_accounts"
                        hint="How many clients this reseller may create"
                    >
                        <input v-model="form.max_accounts" type="number" min="0" :class="inputClass" placeholder="25" />
                    </FormField>
                    <FormField
                        v-if="form.role === 'user'"
                        label="Owned by reseller"
                        :error="form.errors.parent_id"
                    >
                        <select v-model="form.parent_id" :class="inputClass">
                            <option value="">No reseller</option>
                            <option v-for="reseller in resellers" :key="reseller.id" :value="String(reseller.id)">
                                {{ reseller.name }} ({{ reseller.email }})
                            </option>
                        </select>
                    </FormField>
                </div>

                <div class="grid gap-4 sm:grid-cols-2">
                    <FormField label="Plan" :error="form.errors.plan_id" hint="Fills the limits below">
                        <select v-model="form.plan_id" :class="inputClass" @change="applyPlan">
                            <option value="">No plan</option>
                            <option v-for="plan in plans" :key="plan.id" :value="String(plan.id)">
                                {{ plan.name }}
                            </option>
                        </select>
                    </FormField>
                    <FormField label="Server" :error="form.errors.server_id" hint="Empty uses the default server">
                        <select v-model="form.server_id" :class="inputClass">
                            <option value="">Default server</option>
                            <option v-for="server in servers" :key="server.id" :value="String(server.id)">
                                {{ server.name }} · {{ server.accounts }}/{{ server.maxAccounts ?? '∞' }}
                            </option>
                        </select>
                    </FormField>
                </div>

                <label class="flex items-center gap-2 text-[12.5px] text-slate-700">
                    <input
                        v-model="form.suspended"
                        type="checkbox"
                        class="h-3.5 w-3.5 rounded border-slate-300 text-[#2a87ba] focus:ring-[#2a87ba]"
                    />
                    Suspend this account
                </label>

                <div class="rounded-md border border-[#d8e0e7] bg-[#fbfcfd] p-3.5">
                    <p class="text-[12px] font-semibold text-slate-700">Limits</p>
                    <p class="mt-0.5 mb-3 text-[11px] text-slate-500">
                        An empty field uses the plan, then the server default. Zero blocks new items.
                    </p>
                    <div class="grid gap-3 sm:grid-cols-3">
                        <FormField label="Websites" :error="form.errors['limits.websites']">
                            <input v-model="form.limits.websites" type="number" min="0" :class="inputClass" :placeholder="String(defaults.websites)" />
                        </FormField>
                        <FormField label="Databases" :error="form.errors['limits.databases']">
                            <input v-model="form.limits.databases" type="number" min="0" :class="inputClass" :placeholder="String(defaults.databases)" />
                        </FormField>
                        <FormField label="Mailboxes" :error="form.errors['limits.mailboxes']">
                            <input v-model="form.limits.mailboxes" type="number" min="0" :class="inputClass" :placeholder="String(defaults.mailboxes)" />
                        </FormField>
                        <FormField label="FTP accounts" :error="form.errors['limits.ftp_accounts']">
                            <input v-model="form.limits.ftp_accounts" type="number" min="0" :class="inputClass" :placeholder="String(defaults.ftp_accounts)" />
                        </FormField>
                        <FormField label="Disk (MB)" :error="form.errors['limits.disk_mb']">
                            <input v-model="form.limits.disk_mb" type="number" min="0" :class="inputClass" :placeholder="String(defaults.disk_mb)" />
                        </FormField>
                    </div>
                </div>

                <div class="flex items-center justify-end gap-2 pt-1">
                    <button
                        type="button"
                        class="rounded border border-slate-300 px-3.5 py-2 text-[12.5px] font-medium text-slate-600 transition hover:bg-slate-50"
                        @click="modalOpen = false"
                    >
                        Cancel
                    </button>
                    <button
                        type="submit"
                        :disabled="form.processing"
                        class="inline-flex items-center gap-1.5 rounded border border-[#1d6f9d] bg-gradient-to-b from-[#3d9ccd] to-[#2a87ba] px-4 py-2 text-[12.5px] font-semibold text-white shadow-sm transition hover:from-[#46a6d7] hover:to-[#2f91c5] disabled:opacity-60"
                    >
                        <Icon :name="editing ? 'check' : 'plus'" :size="14" />
                        {{ editing ? 'Save account' : 'Create account' }}
                    </button>
                </div>
            </form>
        </Modal>
    </AppLayout>
</template>
