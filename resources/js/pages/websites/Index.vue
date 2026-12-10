<script setup lang="ts">
import { Link, router } from '@inertiajs/vue3';
import { computed, onMounted, ref } from 'vue';
import EngineBadge from '@/components/ui/EngineBadge.vue';
import Icon from '@/components/ui/Icon.vue';
import LimitNotice from '@/components/ui/LimitNotice.vue';
import Modal from '@/components/ui/Modal.vue';
import StatusBadge from '@/components/ui/StatusBadge.vue';
import AppLayout from '@/layouts/AppLayout.vue';
import WebsiteFormModal from '@/pages/websites/WebsiteFormModal.vue';
import {
    convert as convertWebsite,
    destroy as destroyWebsite,
    index as websitesIndex,
    show as showWebsite,
} from '@/routes/websites';
import type {
    AccountOption,
    InstalledStack,
    LimitSummary,
    StatusKey,
    WebsiteRow,
} from '@/types/panel';

const props = defineProps<{
    websites: WebsiteRow[];
    accounts: AccountOption[];
    canAssign: boolean;
    limit: LimitSummary;
    phpVersions: string[];
    stack: InstalledStack;
    defaults: {
        port: number;
        phpVersion: string;
        status: StatusKey;
    };
}>();

const modalOpen = ref(false);
const editing = ref<WebsiteRow | null>(null);
const search = ref('');

const filtered = computed(() => {
    const query = search.value.trim().toLowerCase();

    return props.websites.filter(
        (site) =>
            query === '' ||
            site.domain.includes(query) ||
            (site.owner ?? '').toLowerCase().includes(query) ||
            site.documentRoot.toLowerCase().includes(query) ||
            (site.accountName ?? '').toLowerCase().includes(query),
    );
});

const activeCount = computed(
    () => props.websites.filter((site) => site.status === 'active').length,
);

const selected = ref<number[]>([]);

const allSelected = computed(
    () =>
        filtered.value.length > 0 &&
        filtered.value.every((site) => selected.value.includes(site.id)),
);

const bulkLabels: Record<string, string> = {
    publish: 'Publish the DNS zone of',
    ssl: 'Renew the certificate of',
    backup: 'Back up',
    suspend: 'Suspend',
    activate: 'Activate',
};

function toggleAll(): void {
    selected.value = allSelected.value ? [] : filtered.value.map((site) => site.id);
}

function toggleOne(id: number): void {
    selected.value = selected.value.includes(id)
        ? selected.value.filter((value) => value !== id)
        : [...selected.value, id];
}

function bulk(action: string): void {
    if (selected.value.length === 0) {
        return;
    }

    if (!window.confirm(`${bulkLabels[action]} ${selected.value.length} site(s)?`)) {
        return;
    }

    router.post(
        '/websites/bulk',
        { action, ids: selected.value },
        { preserveScroll: true, onSuccess: () => (selected.value = []) },
    );
}

function openCreate(): void {
    editing.value = null;
    modalOpen.value = true;
}

function openEdit(site: WebsiteRow): void {
    editing.value = site;
    modalOpen.value = true;
}

function closeModal(): void {
    modalOpen.value = false;
}

function remove(site: WebsiteRow): void {
    if (!window.confirm(`Delete ${site.domain} and its virtual host?`)) {
        return;
    }

    router.delete(destroyWebsite(site.id).url, { preserveScroll: true });
}

function convert(site: WebsiteRow): void {
    if (
        !window.confirm(
            `Move ${site.domain} to ${props.stack.engineLabel} with PHP ${props.stack.phpVersions[0] ?? ''}?`,
        )
    ) {
        return;
    }

    router.post(convertWebsite(site.id).url, {}, { preserveScroll: true });
}

onMounted(() => {
    const params = new URLSearchParams(window.location.search);
    const editId = params.get('edit');

    if (params.get('create') === '1') {
        openCreate();
    } else if (editId) {
        const site = props.websites.find((item) => item.id === Number(editId));
        if (site) {
            openEdit(site);
        }
    }
});
</script>

<template>
    <AppLayout
        title="Websites"
        :subtitle="`${websites.length} virtual hosts · ${activeCount} active · ${stack.label} stack, ${stack.engineLabel} only`"
    >
        <LimitNotice label="websites" :limit="limit" />

        <template #actions>
            <button
                type="button"
                class="inline-flex items-center gap-1.5 rounded-xl bg-slate-900 px-3.5 py-2 text-[13px] font-medium text-white shadow-sm transition hover:bg-slate-800"
                @click="openCreate"
            >
                <Icon name="plus" :size="15" />
                New website
            </button>
        </template>

        <div
            class="mb-4 flex flex-col gap-3 rounded-2xl border border-slate-200 bg-white p-3 shadow-sm sm:flex-row sm:items-center sm:justify-end"
        >
            <div class="relative w-full sm:max-w-xs">
                <span
                    class="pointer-events-none absolute top-1/2 left-2.5 -translate-y-1/2 text-slate-400"
                >
                    <Icon name="search" :size="14" />
                </span>
                <input
                    v-model="search"
                    type="search"
                    placeholder="Search domain, owner or path"
                    class="w-full rounded-lg border border-slate-200 bg-slate-50/60 py-1.5 pr-3 pl-8 text-[12.5px] text-slate-700 outline-none transition placeholder:text-slate-400 focus:border-indigo-400 focus:bg-white"
                />
            </div>

            <div v-if="selected.length > 0" class="flex flex-wrap items-center gap-1.5 sm:mr-auto">
                <span class="mr-1 text-[12px] font-medium text-slate-600">
                    {{ selected.length }} selected
                </span>
                <button
                    type="button"
                    class="rounded-lg border border-slate-300 bg-white px-2.5 py-1 text-[11.5px] font-medium text-slate-700 hover:bg-slate-50"
                    @click="bulk('publish')"
                >
                    Publish zone
                </button>
                <button
                    type="button"
                    class="rounded-lg border border-slate-300 bg-white px-2.5 py-1 text-[11.5px] font-medium text-slate-700 hover:bg-slate-50"
                    @click="bulk('ssl')"
                >
                    Renew SSL
                </button>
                <button
                    type="button"
                    class="rounded-lg border border-slate-300 bg-white px-2.5 py-1 text-[11.5px] font-medium text-slate-700 hover:bg-slate-50"
                    @click="bulk('backup')"
                >
                    Back up
                </button>
                <button
                    type="button"
                    class="rounded-lg border border-slate-300 bg-white px-2.5 py-1 text-[11.5px] font-medium text-slate-700 hover:bg-slate-50"
                    @click="bulk('suspend')"
                >
                    Suspend
                </button>
                <button
                    type="button"
                    class="rounded-lg border border-slate-300 bg-white px-2.5 py-1 text-[11.5px] font-medium text-slate-700 hover:bg-slate-50"
                    @click="bulk('activate')"
                >
                    Activate
                </button>
            </div>
        </div>

        <section
            class="overflow-hidden rounded-2xl border border-slate-200 bg-white shadow-sm"
        >
            <div v-if="filtered.length > 0" class="overflow-x-auto">
                <table class="w-full text-left text-[13px]">
                    <thead
                        class="border-b border-slate-200 bg-slate-50/80 text-[11px] tracking-wide text-slate-500 uppercase"
                    >
                        <tr>
                            <th class="px-3 py-3">
                                <input
                                    type="checkbox"
                                    class="h-3.5 w-3.5 rounded border-slate-300"
                                    :checked="allSelected"
                                    aria-label="Select all sites"
                                    @change="toggleAll"
                                />
                            </th>
                            <th class="px-5 py-3 font-medium">Domain</th>
                            <th v-if="canAssign" class="hidden px-3 py-3 font-medium md:table-cell">
                                Account
                            </th>
                            <th class="px-3 py-3 font-medium">Engine</th>
                            <th class="hidden px-3 py-3 font-medium md:table-cell">
                                PHP
                            </th>
                            <th class="hidden px-3 py-3 font-medium lg:table-cell">
                                Document root
                            </th>
                            <th class="hidden px-3 py-3 font-medium sm:table-cell">
                                TLS
                            </th>
                            <th class="px-3 py-3 font-medium">Status</th>
                            <th class="px-5 py-3 text-right font-medium">
                                Actions
                            </th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100">
                        <tr
                            v-for="site in filtered"
                            :key="site.id"
                            class="transition hover:bg-slate-50/70"
                        >
                            <td class="px-3 py-3">
                                <input
                                    type="checkbox"
                                    class="h-3.5 w-3.5 rounded border-slate-300"
                                    :checked="selected.includes(site.id)"
                                    :aria-label="`Select ${site.domain}`"
                                    @change="toggleOne(site.id)"
                                />
                            </td>
                            <td class="px-5 py-3">
                                <Link
                                    :href="showWebsite(site.id).url"
                                    class="font-medium text-slate-900 hover:text-indigo-600"
                                >
                                    {{ site.domain }}
                                </Link>
                                <p
                                    class="mt-0.5 text-[11px] text-slate-400"
                                    :title="site.owner ?? undefined"
                                >
                                    {{ site.owner ?? 'Unassigned' }}
                                </p>
                            </td>
                            <td v-if="canAssign" class="hidden px-3 py-3 text-slate-600 md:table-cell">
                                {{ site.accountName ?? 'No account' }}
                            </td>
                            <td class="px-3 py-3">
                                <EngineBadge
                                    :engine="site.engine"
                                    :label="site.engineLabel"
                                />
                                <p
                                    v-if="site.engine !== stack.engine"
                                    class="mt-1 text-[10.5px] font-semibold text-amber-600"
                                >
                                    engine mismatch
                                </p>
                            </td>
                            <td
                                class="hidden px-3 py-3 font-mono text-[12px] text-slate-600 md:table-cell"
                            >
                                {{ site.phpVersion }}
                            </td>
                            <td
                                class="hidden max-w-[220px] truncate px-3 py-3 font-mono text-[11.5px] text-slate-500 lg:table-cell"
                                :title="site.documentRoot"
                            >
                                {{ site.documentRoot }}
                            </td>
                            <td class="hidden px-3 py-3 sm:table-cell">
                                <span
                                    class="inline-flex items-center gap-1 text-[11.5px]"
                                    :class="
                                        site.sslEnabled
                                            ? 'text-emerald-600'
                                            : 'text-slate-400'
                                    "
                                >
                                    <Icon
                                        :name="site.sslEnabled ? 'lock' : 'x'"
                                        :size="13"
                                    />
                                    {{ site.sslEnabled ? 'SSL' : 'Off' }}
                                </span>
                            </td>
                            <td class="px-3 py-3">
                                <StatusBadge
                                    :status="site.status"
                                    :label="site.statusLabel"
                                />
                            </td>
                            <td class="px-5 py-3">
                                <div class="flex items-center justify-end gap-1">
                                    <button
                                        v-if="site.engine !== stack.engine"
                                        type="button"
                                        class="rounded-lg p-1.5 text-amber-500 transition hover:bg-amber-50 hover:text-amber-700"
                                        :title="`Move to ${stack.engineLabel}`"
                                        @click="convert(site)"
                                    >
                                        <Icon name="bolt" :size="15" />
                                    </button>
                                    <Link
                                        :href="showWebsite(site.id).url"
                                        class="rounded-lg p-1.5 text-slate-400 transition hover:bg-slate-100 hover:text-slate-700"
                                        title="View configuration"
                                    >
                                        <Icon name="code" :size="15" />
                                    </Link>
                                    <button
                                        type="button"
                                        class="rounded-lg p-1.5 text-slate-400 transition hover:bg-slate-100 hover:text-slate-700"
                                        title="Edit website"
                                        @click="openEdit(site)"
                                    >
                                        <Icon name="pencil" :size="15" />
                                    </button>
                                    <button
                                        type="button"
                                        class="rounded-lg p-1.5 text-slate-400 transition hover:bg-rose-50 hover:text-rose-600"
                                        title="Delete website"
                                        @click="remove(site)"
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
                    <Icon name="globe" :size="20" />
                </span>
                <div>
                    <p class="text-[13px] font-medium text-slate-700">
                        {{ websites.length === 0 ? 'No websites yet' : 'No matches' }}
                    </p>
                    <p class="mt-0.5 text-[12px] text-slate-500">
                        {{
                            websites.length === 0
                                ? 'Create a virtual host on the Apache + Nginx hybrid setup.'
                                : 'Try a different search term.'
                        }}
                    </p>
                </div>
                <button
                    v-if="websites.length === 0"
                    type="button"
                    class="inline-flex items-center gap-1.5 rounded-lg bg-slate-900 px-3 py-1.5 text-[12px] font-medium text-white hover:bg-slate-800"
                    @click="openCreate"
                >
                    <Icon name="plus" :size="13" />
                    Create website
                </button>
            </div>
        </section>

        <Modal
            :open="modalOpen"
            :title="editing ? `Edit ${editing.domain}` : 'New website'"
            :description="
                editing
                    ? 'Changes regenerate the virtual host for the selected engine.'
                    : `This server runs ${stack.engineLabel}; the virtual host is written in that format.`
            "
            wide
            @close="closeModal"
        >
            <WebsiteFormModal
                v-if="modalOpen"
                :site="editing"
                :php-versions="phpVersions"
                :defaults="defaults"
                :accounts="accounts"
                @close="closeModal"
            />
        </Modal>
    </AppLayout>
</template>
