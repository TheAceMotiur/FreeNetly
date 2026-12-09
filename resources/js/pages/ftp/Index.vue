<script setup lang="ts">
import { router, useForm } from '@inertiajs/vue3';
import { computed, onMounted, ref } from 'vue';
import FormField from '@/components/ui/FormField.vue';
import Icon from '@/components/ui/Icon.vue';
import LimitNotice from '@/components/ui/LimitNotice.vue';
import Modal from '@/components/ui/Modal.vue';
import StatusBadge from '@/components/ui/StatusBadge.vue';
import AppLayout from '@/layouts/AppLayout.vue';
import { formatMegabytes } from '@/lib/format';
import {
    destroy as destroyFtp,
    index as ftpIndex,
    store as storeFtp,
    update as updateFtp,
} from '@/routes/ftp';
import type {
    FtpRow,
    LimitSummary,
    ProtocolKey,
    ProtocolOption,
    StatusKey,
} from '@/types/panel';

const props = defineProps<{
    accounts: FtpRow[];
    protocols: ProtocolOption[];
    totalQuotaMb: number;
    limit: LimitSummary;
    defaults: {
        protocol: ProtocolKey;
        quotaMb: number;
        status: StatusKey;
    };
}>();

interface FtpForm {
    username: string;
    home_directory: string;
    protocol: ProtocolKey;
    quota_mb: number;
    password: string;
    status: StatusKey;
}

function blank(): FtpForm {
    return {
        username: '',
        home_directory: '',
        protocol: props.defaults.protocol,
        quota_mb: props.defaults.quotaMb,
        password: '',
        status: props.defaults.status,
    };
}

const form = useForm<FtpForm>(blank());
const modalOpen = ref(false);
const editing = ref<FtpRow | null>(null);

const inputClass =
    'w-full rounded-xl border border-slate-300 bg-white px-3 py-2 text-[13px] text-slate-900 shadow-sm outline-none transition placeholder:text-slate-400 focus:border-indigo-500 focus:ring-2 focus:ring-indigo-500/20';

const protocolCounts = computed(() => {
    const counts: Record<string, number> = {};
    for (const account of props.accounts) {
        counts[account.protocol] = (counts[account.protocol] ?? 0) + 1;
    }

    return counts;
});

function openCreate(): void {
    editing.value = null;
    form.defaults(blank());
    form.reset();
    form.clearErrors();
    modalOpen.value = true;
}

function openEdit(account: FtpRow): void {
    editing.value = account;
    form.defaults({
        username: account.username,
        home_directory: account.homeDirectory,
        protocol: account.protocol,
        quota_mb: account.quotaMb,
        password: '',
        status: account.status,
    });
    form.reset();
    form.clearErrors();
    modalOpen.value = true;
}

function closeModal(): void {
    modalOpen.value = false;
}

function submit(): void {
    const options = { preserveScroll: true, onSuccess: () => closeModal() };

    if (editing.value) {
        form.put(updateFtp(editing.value.id).url, options);
    } else {
        form.post(storeFtp().url, options);
    }
}

function remove(account: FtpRow): void {
    if (!window.confirm(`Remove the FTP account ${account.username}?`)) {
        return;
    }

    router.delete(destroyFtp(account.id).url, { preserveScroll: true });
}

function suggestHomeDirectory(): void {
    if (form.home_directory === '' && form.username !== '') {
        form.home_directory = `/var/www/${form.username.replace(/_/g, '.')}/public_html`;
    }
}

onMounted(() => {
    const params = new URLSearchParams(window.location.search);
    const editId = params.get('edit');

    if (params.get('create') === '1') {
        openCreate();
    } else if (editId) {
        const account = props.accounts.find(
            (item) => item.id === Number(editId),
        );
        if (account) {
            openEdit(account);
        }
    }
});
</script>

<template>
    <AppLayout
        title="FTP / SFTP"
        :subtitle="`${accounts.length} transfer accounts · ${formatMegabytes(totalQuotaMb)} of quota · ${protocols.map((protocol) => protocol.label).join(', ')}`"
    >
        <LimitNotice label="FTP accounts" :limit="limit" />

        <template #actions>
            <button
                type="button"
                class="inline-flex items-center gap-1.5 rounded-xl bg-slate-900 px-3.5 py-2 text-[13px] font-medium text-white shadow-sm transition hover:bg-slate-800"
                @click="openCreate"
            >
                <Icon name="plus" :size="15" />
                New account
            </button>
        </template>

        <div class="mb-4 grid gap-3 sm:grid-cols-3">
            <div
                class="rounded-2xl border border-slate-200 bg-white p-4 shadow-sm"
            >
                <p class="text-[11px] tracking-wide text-slate-400 uppercase">
                    Accounts
                </p>
                <p class="mt-1 text-xl font-semibold text-slate-900">
                    {{ accounts.length }}
                </p>
            </div>
            <div
                class="rounded-2xl border border-slate-200 bg-white p-4 shadow-sm"
            >
                <p class="text-[11px] tracking-wide text-slate-400 uppercase">
                    Quota allocated
                </p>
                <p class="mt-1 text-xl font-semibold text-slate-900">
                    {{ formatMegabytes(totalQuotaMb) }}
                </p>
            </div>
            <div
                class="rounded-2xl border border-slate-200 bg-white p-4 shadow-sm"
            >
                <p class="text-[11px] tracking-wide text-slate-400 uppercase">
                    By protocol
                </p>
                <p class="mt-1 flex flex-wrap items-center gap-3 text-[12px] text-slate-600">
                    <span
                        v-for="protocol in protocols"
                        :key="protocol.value"
                        class="inline-flex items-center gap-1.5"
                    >
                        <Icon
                            :name="protocol.isEncrypted ? 'lock' : 'folder'"
                            :size="12"
                            :class="
                                protocol.isEncrypted
                                    ? 'text-emerald-500'
                                    : 'text-slate-400'
                            "
                        />
                        {{ protocol.label }}
                        <span class="font-medium text-slate-900">
                            {{ protocolCounts[protocol.value] ?? 0 }}
                        </span>
                    </span>
                </p>
            </div>
        </div>

        <section
            class="overflow-hidden rounded-2xl border border-slate-200 bg-white shadow-sm"
        >
            <div v-if="accounts.length > 0" class="overflow-x-auto">
                <table class="w-full text-left text-[13px]">
                    <thead
                        class="border-b border-slate-200 bg-slate-50/80 text-[11px] tracking-wide text-slate-500 uppercase"
                    >
                        <tr>
                            <th class="px-5 py-3 font-medium">Username</th>
                            <th class="px-3 py-3 font-medium">Protocol</th>
                            <th class="hidden px-3 py-3 font-medium md:table-cell">
                                Home directory
                            </th>
                            <th class="px-3 py-3 font-medium">Quota</th>
                            <th class="px-3 py-3 font-medium">Status</th>
                            <th class="px-5 py-3 text-right font-medium">
                                Actions
                            </th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100">
                        <tr
                            v-for="account in accounts"
                            :key="account.id"
                            class="transition hover:bg-slate-50/70"
                        >
                            <td class="px-5 py-3">
                                <div class="flex items-center gap-2">
                                    <span
                                        class="flex h-7 w-7 items-center justify-center rounded-lg bg-slate-100 text-slate-500"
                                    >
                                        <Icon name="folder" :size="13" />
                                    </span>
                                    <span
                                        class="font-mono text-[12px] font-medium text-slate-800"
                                    >
                                        {{ account.username }}
                                    </span>
                                </div>
                            </td>
                            <td class="px-3 py-3">
                                <span
                                    class="inline-flex items-center gap-1 rounded-md px-2 py-1 text-[11px] font-medium"
                                    :class="
                                        account.protocol === 'ftp'
                                            ? 'bg-slate-100 text-slate-600'
                                            : 'bg-emerald-50 text-emerald-700'
                                    "
                                    :title="`Port ${account.port}`"
                                >
                                    <Icon
                                        :name="
                                            account.protocol === 'ftp'
                                                ? 'folder'
                                                : 'lock'
                                        "
                                        :size="11"
                                    />
                                    {{ account.protocolLabel }}
                                    <span class="font-normal opacity-70">
                                        :{{ account.port }}
                                    </span>
                                </span>
                            </td>
                            <td
                                class="hidden max-w-[260px] truncate px-3 py-3 font-mono text-[11.5px] text-slate-500 md:table-cell"
                                :title="account.homeDirectory"
                            >
                                {{ account.homeDirectory }}
                            </td>
                            <td class="px-3 py-3 text-[12px] text-slate-600">
                                {{ formatMegabytes(account.quotaMb) }}
                            </td>
                            <td class="px-3 py-3">
                                <StatusBadge
                                    :status="account.status"
                                    :label="account.statusLabel"
                                />
                            </td>
                            <td class="px-5 py-3">
                                <div class="flex items-center justify-end gap-1">
                                    <button
                                        type="button"
                                        class="rounded-lg p-1.5 text-slate-400 transition hover:bg-slate-100 hover:text-slate-700"
                                        title="Edit account"
                                        @click="openEdit(account)"
                                    >
                                        <Icon name="pencil" :size="15" />
                                    </button>
                                    <button
                                        type="button"
                                        class="rounded-lg p-1.5 text-slate-400 transition hover:bg-rose-50 hover:text-rose-600"
                                        title="Delete account"
                                        @click="remove(account)"
                                    >
                                        <Icon name="trash" :size="15" />
                                    </button>
                                </div>
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>

            <div
                v-else
                class="flex flex-col items-center gap-3 px-5 py-16 text-center"
            >
                <span
                    class="flex h-11 w-11 items-center justify-center rounded-xl bg-slate-100 text-slate-400"
                >
                    <Icon name="folder" :size="20" />
                </span>
                <div>
                    <p class="text-[13px] font-medium text-slate-700">
                        No transfer accounts
                    </p>
                    <p class="mt-0.5 text-[12px] text-slate-500">
                        Give a developer or deploy script access over the
                        protocols the installed stack supports.
                    </p>
                </div>
                <button
                    type="button"
                    class="inline-flex items-center gap-1.5 rounded-lg bg-slate-900 px-3 py-1.5 text-[12px] font-medium text-white hover:bg-slate-800"
                    @click="openCreate"
                >
                    <Icon name="plus" :size="13" />
                    Add account
                </button>
            </div>
        </section>

        <Modal
            :open="modalOpen"
            :title="editing ? `Edit ${editing.username}` : 'New transfer account'"
            description="Pick the transport: plain FTP, TLS-wrapped FTPS or SFTP over SSH."
            @close="closeModal"
        >
            <form class="space-y-4" @submit.prevent="submit">
                <div class="grid gap-4 sm:grid-cols-2">
                    <FormField
                        label="Username"
                        :error="form.errors.username"
                        hint="no spaces"
                    >
                        <input
                            v-model="form.username"
                            type="text"
                            :class="inputClass"
                            placeholder="deploy_site"
                            autocomplete="off"
                            @blur="suggestHomeDirectory"
                        />
                    </FormField>
                    <FormField label="Quota (MB)" :error="form.errors.quota_mb">
                        <input
                            v-model.number="form.quota_mb"
                            type="number"
                            min="0"
                            max="1024000"
                            :class="inputClass"
                        />
                    </FormField>
                </div>

                <div>
                    <p class="mb-1.5 text-[13px] font-medium text-slate-700">
                        Protocol
                    </p>
                    <div class="grid gap-2 sm:grid-cols-3">
                        <label
                            v-for="protocol in protocols"
                            :key="protocol.value"
                            class="cursor-pointer rounded-xl border p-3 transition"
                            :class="
                                form.protocol === protocol.value
                                    ? 'border-indigo-500 bg-indigo-50/60 ring-1 ring-indigo-500/20'
                                    : 'border-slate-200 hover:border-slate-300 hover:bg-slate-50/60'
                            "
                        >
                            <input
                                v-model="form.protocol"
                                type="radio"
                                class="sr-only"
                                :value="protocol.value"
                            />
                            <div class="flex items-center justify-between">
                                <span
                                    class="text-[12.5px] font-medium text-slate-800"
                                >
                                    {{ protocol.label }}
                                </span>
                                <Icon
                                    :name="protocol.isEncrypted ? 'lock' : 'folder'"
                                    :size="12"
                                    :class="
                                        protocol.isEncrypted
                                            ? 'text-emerald-500'
                                            : 'text-slate-400'
                                    "
                                />
                            </div>
                            <p class="mt-1 text-[11px] leading-4 text-slate-500">
                                {{ protocol.tagline }}
                            </p>
                        </label>
                    </div>
                    <p
                        v-if="form.errors.protocol"
                        class="mt-1.5 text-xs text-rose-600"
                    >
                        {{ form.errors.protocol }}
                    </p>
                </div>

                <FormField
                    label="Home directory"
                    :error="form.errors.home_directory"
                    hint="absolute path"
                >
                    <input
                        v-model="form.home_directory"
                        type="text"
                        :class="inputClass"
                        placeholder="/var/www/example.com/public_html"
                        autocomplete="off"
                    />
                </FormField>

                <div class="grid gap-4 sm:grid-cols-2">
                    <FormField label="Status" :error="form.errors.status">
                        <select v-model="form.status" :class="inputClass">
                            <option value="active">Active</option>
                            <option value="suspended">Suspended</option>
                        </select>
                    </FormField>
                    <FormField
                        label="Password"
                        :error="form.errors.password"
                        :hint="editing ? 'leave blank to keep' : 'leave blank to generate'"
                    >
                        <input
                            v-model="form.password"
                            type="password"
                            :class="inputClass"
                            placeholder="••••••••••••"
                            autocomplete="new-password"
                        />
                    </FormField>
                </div>

                <div class="flex items-center justify-end gap-2 pt-1">
                    <button
                        type="button"
                        class="rounded-xl border border-slate-300 px-3.5 py-2 text-[13px] font-medium text-slate-600 transition hover:bg-slate-50"
                        @click="closeModal"
                    >
                        Cancel
                    </button>
                    <button
                        type="submit"
                        :disabled="form.processing"
                        class="inline-flex items-center gap-1.5 rounded-xl bg-slate-900 px-4 py-2 text-[13px] font-medium text-white shadow-sm transition hover:bg-slate-800 disabled:opacity-60"
                    >
                        <Icon :name="editing ? 'check' : 'plus'" :size="14" />
                        {{ editing ? 'Save changes' : 'Create account' }}
                    </button>
                </div>
            </form>
        </Modal>
    </AppLayout>
</template>
