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
    destroy as destroyMail,
    index as mailIndex,
    store as storeMail,
    update as updateMail,
} from '@/routes/mail';
import type { LimitSummary, MailRow, StatusKey } from '@/types/panel';

const props = defineProps<{
    accounts: MailRow[];
    domains: string[];
    totalQuotaMb: number;
    limit: LimitSummary;
    defaults: {
        quotaMb: number;
        status: StatusKey;
    };
}>();

interface MailForm {
    email: string;
    quota_mb: number;
    forward_to: string;
    password: string;
    status: StatusKey;
}

function blank(): MailForm {
    return {
        email: '',
        quota_mb: props.defaults.quotaMb,
        forward_to: '',
        password: '',
        status: props.defaults.status,
    };
}

const form = useForm<MailForm>(blank());
const modalOpen = ref(false);
const editing = ref<MailRow | null>(null);

const inputClass =
    'w-full rounded-xl border border-slate-300 bg-white px-3 py-2 text-[13px] text-slate-900 shadow-sm outline-none transition placeholder:text-slate-400 focus:border-indigo-500 focus:ring-2 focus:ring-indigo-500/20';

const forwardedCount = computed(
    () => props.accounts.filter((account) => account.forwardTo).length,
);

function applyMaps(): void {
    router.post('/mail/apply', {}, { preserveScroll: true });
}

function openCreate(): void {
    editing.value = null;
    form.defaults(blank());
    form.reset();
    form.clearErrors();
    modalOpen.value = true;
}

function openEdit(account: MailRow): void {
    editing.value = account;
    form.defaults({
        email: account.email,
        quota_mb: account.quotaMb,
        forward_to: account.forwardTo ?? '',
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
        form.put(updateMail(editing.value.id).url, options);
    } else {
        form.post(storeMail().url, options);
    }
}

function remove(account: MailRow): void {
    if (!window.confirm(`Delete the mailbox ${account.email}?`)) {
        return;
    }

    router.delete(destroyMail(account.id).url, { preserveScroll: true });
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
        title="Email"
        :subtitle="`${accounts.length} mailboxes · ${formatMegabytes(totalQuotaMb)} of quota · SMTP, IMAP and POP3`"
    >
        <LimitNotice label="mailboxes" :limit="limit" />

        <template #actions>
            <button
                type="button"
                class="inline-flex items-center gap-1.5 rounded-xl border border-slate-300 bg-white px-3.5 py-2 text-[13px] font-medium text-slate-700 shadow-sm transition hover:border-slate-400"
                @click="applyMaps"
            >
                <Icon name="terminal" :size="15" />
                Apply mail maps
            </button>
            <button
                type="button"
                class="inline-flex items-center gap-1.5 rounded-xl bg-slate-900 px-3.5 py-2 text-[13px] font-medium text-white shadow-sm transition hover:bg-slate-800"
                @click="openCreate"
            >
                <Icon name="plus" :size="15" />
                New mailbox
            </button>
        </template>

        <div class="mb-4 grid gap-3 sm:grid-cols-3">
            <div
                class="rounded-2xl border border-slate-200 bg-white p-4 shadow-sm"
            >
                <p class="text-[11px] tracking-wide text-slate-400 uppercase">
                    Mailboxes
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
                    Domains
                </p>
                <p class="mt-1 text-xl font-semibold text-slate-900">
                    {{ domains.length }}
                    <span class="text-[11px] font-normal text-slate-400">
                        · {{ forwardedCount }} forwarding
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
                            <th class="px-5 py-3 font-medium">Mailbox</th>
                            <th class="px-3 py-3 font-medium">Domain</th>
                            <th class="px-3 py-3 font-medium">Quota</th>
                            <th class="hidden px-3 py-3 font-medium md:table-cell">
                                Forwarding
                            </th>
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
                                        <Icon name="mail" :size="13" />
                                    </span>
                                    <span
                                        class="text-[12.5px] font-medium text-slate-800"
                                    >
                                        {{ account.email }}
                                    </span>
                                </div>
                            </td>
                            <td class="px-3 py-3 text-[12px] text-slate-600">
                                {{ account.domain }}
                            </td>
                            <td class="px-3 py-3 text-[12px] text-slate-600">
                                {{ formatMegabytes(account.quotaMb) }}
                            </td>
                            <td
                                class="hidden px-3 py-3 text-[12px] text-slate-500 md:table-cell"
                            >
                                {{ account.forwardTo ?? '—' }}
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
                                        title="Edit mailbox"
                                        @click="openEdit(account)"
                                    >
                                        <Icon name="pencil" :size="15" />
                                    </button>
                                    <button
                                        type="button"
                                        class="rounded-lg p-1.5 text-slate-400 transition hover:bg-rose-50 hover:text-rose-600"
                                        title="Delete mailbox"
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
                    <Icon name="mail" :size="20" />
                </span>
                <div>
                    <p class="text-[13px] font-medium text-slate-700">
                        No mailboxes yet
                    </p>
                    <p class="mt-0.5 text-[12px] text-slate-500">
                        Create a mailbox on any hosted domain with its own quota.
                    </p>
                </div>
                <button
                    type="button"
                    class="inline-flex items-center gap-1.5 rounded-lg bg-slate-900 px-3 py-1.5 text-[12px] font-medium text-white hover:bg-slate-800"
                    @click="openCreate"
                >
                    <Icon name="plus" :size="13" />
                    Create mailbox
                </button>
            </div>
        </section>

        <Modal
            :open="modalOpen"
            :title="editing ? `Edit ${editing.email}` : 'New mailbox'"
            description="Mailboxes are served over SMTP, IMAP and POP3 with a per-account quota."
            @close="closeModal"
        >
            <form class="space-y-4" @submit.prevent="submit">
                <FormField
                    label="Email address"
                    :error="form.errors.email"
                    hint="local-part@domain"
                >
                    <input
                        v-model="form.email"
                        type="email"
                        :class="inputClass"
                        placeholder="team@example.com"
                        autocomplete="off"
                        list="mail-domains"
                    />
                    <datalist id="mail-domains">
                        <option
                            v-for="domain in domains"
                            :key="domain"
                            :value="`@${domain}`"
                        />
                    </datalist>
                </FormField>

                <div class="grid gap-4 sm:grid-cols-2">
                    <FormField label="Quota (MB)" :error="form.errors.quota_mb">
                        <input
                            v-model.number="form.quota_mb"
                            type="number"
                            min="0"
                            max="102400"
                            :class="inputClass"
                        />
                    </FormField>
                    <FormField label="Status" :error="form.errors.status">
                        <select v-model="form.status" :class="inputClass">
                            <option value="active">Active</option>
                            <option value="suspended">Suspended</option>
                        </select>
                    </FormField>
                </div>

                <FormField
                    label="Forward to"
                    :error="form.errors.forward_to"
                    hint="optional"
                >
                    <input
                        v-model="form.forward_to"
                        type="email"
                        :class="inputClass"
                        placeholder="inbox@example.com"
                        autocomplete="off"
                    />
                </FormField>

                <FormField
                    label="Password"
                    :error="form.errors.password"
                    :hint="editing ? 'leave blank to keep current' : 'leave blank to generate'"
                >
                    <input
                        v-model="form.password"
                        type="password"
                        :class="inputClass"
                        placeholder="••••••••••••"
                        autocomplete="new-password"
                    />
                </FormField>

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
                        {{ editing ? 'Save changes' : 'Create mailbox' }}
                    </button>
                </div>
            </form>
        </Modal>
    </AppLayout>
</template>
