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
    destroy as destroyDatabase,
    index as databasesIndex,
    store as storeDatabase,
    update as updateDatabase,
} from '@/routes/databases';
import type {
    DatabaseEngineOption,
    DatabaseRow,
    LimitSummary,
    StatusKey,
} from '@/types/panel';

const props = defineProps<{
    databases: DatabaseRow[];
    engines: DatabaseEngineOption[];
    charsets: string[];
    totalSizeMb: number;
    limit: LimitSummary;
    defaults: {
        engine: 'mysql' | 'mariadb';
        charset: string;
        status: StatusKey;
    };
}>();

interface DatabaseForm {
    name: string;
    engine: 'mysql' | 'mariadb';
    username: string;
    charset: string;
    password: string;
    status: StatusKey;
}

function blank(): DatabaseForm {
    return {
        name: '',
        engine: props.defaults.engine,
        username: '',
        charset: props.defaults.charset,
        password: '',
        status: props.defaults.status,
    };
}

const form = useForm<DatabaseForm>(blank());
const modalOpen = ref(false);
const editing = ref<DatabaseRow | null>(null);

const inputClass =
    'w-full rounded-xl border border-slate-300 bg-white px-3 py-2 text-[13px] text-slate-900 shadow-sm outline-none transition placeholder:text-slate-400 focus:border-indigo-500 focus:ring-2 focus:ring-indigo-500/20';

const engineCounts = computed(() => {
    const counts: Record<string, number> = {};
    for (const database of props.databases) {
        counts[database.engine] = (counts[database.engine] ?? 0) + 1;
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

function openEdit(database: DatabaseRow): void {
    editing.value = database;
    form.defaults({
        name: database.name,
        engine: database.engine,
        username: database.username,
        charset: database.charset,
        password: '',
        status: database.status,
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
        form.put(updateDatabase(editing.value.id).url, options);
    } else {
        form.post(storeDatabase().url, options);
    }
}

function dump(database: DatabaseRow): void {
    router.post(`/databases/${database.id}/dump`, {}, { preserveScroll: true });
}

function restore(database: DatabaseRow): void {
    if (window.confirm(`Restore the last dump into ${database.name}?`)) {
        router.post(`/databases/${database.id}/restore`, {}, { preserveScroll: true });
    }
}

function addUser(database: DatabaseRow): void {
    const username = window.prompt('Database user name:');
    if (username) {
        router.post(`/databases/${database.id}/users`, { username, host: 'localhost' }, { preserveScroll: true });
    }
}

interface RemoteHost {
    id: number;
    host: string;
    note: string | null;
    added: string | null;
}

const remoteHosts = ref<RemoteHost[]>([]);
const remoteHost = ref('');
const remoteNote = ref('');

async function loadRemoteHosts(): Promise<void> {
    const response = await fetch('/remote-databases', { headers: { Accept: 'application/json' } });

    if (response.ok) {
        const body = await response.json();
        remoteHosts.value = body.hosts ?? [];
    }
}

function addRemoteHost(): void {
    if (remoteHost.value.trim() === '') {
        return;
    }

    router.post(
        '/remote-databases',
        { host: remoteHost.value, note: remoteNote.value },
        {
            preserveScroll: true,
            onSuccess: () => {
                remoteHost.value = '';
                remoteNote.value = '';
                loadRemoteHosts();
            },
        },
    );
}

function removeRemoteHost(row: RemoteHost): void {
    router.delete(`/remote-databases/${row.id}`, { preserveScroll: true, onSuccess: () => loadRemoteHosts() });
}

function editPrivileges(database: DatabaseRow, user: { id: number; username: string; privileges: string[] }): void {
    const input = window.prompt(`Privileges for ${user.username} (comma separated):`, user.privileges.join(', '));

    if (!input) {
        return;
    }

    const privileges = input
        .split(',')
        .map((value) => value.trim())
        .filter((value) => value !== '');

    router.post(`/databases/${database.id}/users/${user.id}/privileges`, { privileges }, { preserveScroll: true });
}

function remove(database: DatabaseRow): void {
    if (!window.confirm(`Drop the database ${database.name}?`)) {
        return;
    }

    router.delete(destroyDatabase(database.id).url, { preserveScroll: true });
}

function suggestUsername(): void {
    if (form.username === '' && form.name !== '') {
        form.username = `${form.name.slice(0, 16)}_user`;
    }
}

onMounted(() => {
    loadRemoteHosts();

    const params = new URLSearchParams(window.location.search);
    const editId = params.get('edit');

    if (params.get('create') === '1') {
        openCreate();
    } else if (editId) {
        const database = props.databases.find(
            (item) => item.id === Number(editId),
        );
        if (database) {
            openEdit(database);
        }
    }
});
</script>

<template>
    <AppLayout
        title="Databases"
        :subtitle="`${databases.length} provisioned on ${engines.map((engine) => engine.label).join(' / ')} · ${formatMegabytes(totalSizeMb)} in use`"
    >
        <LimitNotice label="databases" :limit="limit" />

        <template #actions>
            <button
                type="button"
                class="inline-flex items-center gap-1.5 rounded-xl bg-slate-900 px-3.5 py-2 text-[13px] font-medium text-white shadow-sm transition hover:bg-slate-800"
                @click="openCreate"
            >
                <Icon name="plus" :size="15" />
                New database
            </button>
        </template>

        <div class="mb-4 grid gap-3 sm:grid-cols-3">
            <div
                class="rounded-2xl border border-slate-200 bg-white p-4 shadow-sm"
            >
                <p class="text-[11px] tracking-wide text-slate-400 uppercase">
                    Databases
                </p>
                <p class="mt-1 text-xl font-semibold text-slate-900">
                    {{ databases.length }}
                </p>
            </div>
            <div
                class="rounded-2xl border border-slate-200 bg-white p-4 shadow-sm"
            >
                <p class="text-[11px] tracking-wide text-slate-400 uppercase">
                    Storage used
                </p>
                <p class="mt-1 text-xl font-semibold text-slate-900">
                    {{ formatMegabytes(totalSizeMb) }}
                </p>
            </div>
            <div
                class="rounded-2xl border border-slate-200 bg-white p-4 shadow-sm"
            >
                <p class="text-[11px] tracking-wide text-slate-400 uppercase">
                    By engine
                </p>
                <p class="mt-1 flex items-center gap-3 text-[12px] text-slate-600">
                    <span
                        v-for="engine in engines"
                        :key="engine.value"
                        class="inline-flex items-center gap-1.5"
                    >
                        <span class="h-1.5 w-1.5 rounded-full bg-slate-400" />
                        {{ engine.label }}
                        <span class="font-medium text-slate-900">
                            {{ engineCounts[engine.value] ?? 0 }}
                        </span>
                    </span>
                </p>
            </div>
        </div>

        <section class="mb-4 rounded-2xl border border-slate-200 bg-white p-4 shadow-sm">
            <p class="mb-2 text-[12px] font-semibold text-slate-700">Remote access</p>
            <p class="mb-2 text-[11.5px] text-slate-500">One address at a time. The panel opens the firewall and adds a MySQL login for each database user.</p>
            <div class="mb-2 flex flex-wrap gap-2">
                <input v-model="remoteHost" :class="inputClass + ' max-w-[180px]'" placeholder="203.0.113.10" />
                <input v-model="remoteNote" :class="inputClass + ' max-w-[200px]'" placeholder="Note (optional)" />
                <button type="button" class="rounded border border-slate-300 bg-white px-3 py-1.5 text-[12px] font-medium text-slate-700" @click="addRemoteHost">
                    Allow address
                </button>
            </div>
            <ul v-if="remoteHosts.length" class="divide-y divide-slate-100 text-[12px]">
                <li v-for="row in remoteHosts" :key="row.id" class="flex items-center justify-between gap-2 py-1.5">
                    <span class="font-mono text-[11.5px]">{{ row.host }} <span class="text-slate-400">{{ row.note ?? '' }}</span></span>
                    <button type="button" class="text-slate-400 hover:text-rose-600" @click="removeRemoteHost(row)">
                        <Icon name="trash" :size="13" />
                    </button>
                </li>
            </ul>
            <p v-else class="text-[12px] text-slate-500">No remote address is allowed.</p>
        </section>

        <section class="mb-4 rounded-2xl border border-slate-200 bg-white p-4 shadow-sm">
            <p class="mb-2 text-[12px] font-semibold text-slate-700">Database tools</p>
            <ul class="divide-y divide-slate-100 text-[12px]">
                <li v-for="database in databases" :key="database.id" class="flex flex-wrap items-center justify-between gap-2 py-2">
                    <span class="font-mono text-[11.5px]">{{ database.name }} <span class="text-slate-400">· {{ database.users ?? 0 }} user(s) · {{ database.dumpAt ? `dump ${database.dumpAt}` : 'no dump' }}</span></span>
                    <span class="flex flex-wrap gap-1">
                        <button type="button" class="rounded border border-slate-300 bg-white px-2 py-1 text-[11px]" @click="dump(database)">Dump</button>
                        <button type="button" class="rounded border border-slate-300 bg-white px-2 py-1 text-[11px]" :disabled="!database.hasDump" @click="restore(database)">Restore</button>
                        <button type="button" class="rounded border border-slate-300 bg-white px-2 py-1 text-[11px]" @click="addUser(database)">Add user</button>
                        <button
                            v-for="user in database.userRows ?? []"
                            :key="user.id"
                            type="button"
                            class="rounded border border-slate-300 bg-white px-2 py-1 text-[11px]"
                            @click="editPrivileges(database, user)"
                        >
                            {{ user.username }} rights
                        </button>
                        <a v-if="database.phpmyadminUrl" :href="database.phpmyadminUrl" class="rounded border border-slate-300 bg-white px-2 py-1 text-[11px]">phpMyAdmin</a>
                    </span>
                </li>
            </ul>
            <p v-if="databases.length === 0" class="text-[12px] text-slate-500">No database yet.</p>
        </section>

        <section
            class="overflow-hidden rounded-2xl border border-slate-200 bg-white shadow-sm"
        >
            <div v-if="databases.length > 0" class="overflow-x-auto">
                <table class="w-full text-left text-[13px]">
                    <thead
                        class="border-b border-slate-200 bg-slate-50/80 text-[11px] tracking-wide text-slate-500 uppercase"
                    >
                        <tr>
                            <th class="px-5 py-3 font-medium">Database</th>
                            <th class="px-3 py-3 font-medium">Engine</th>
                            <th class="hidden px-3 py-3 font-medium sm:table-cell">
                                User
                            </th>
                            <th class="hidden px-3 py-3 font-medium md:table-cell">
                                Charset
                            </th>
                            <th class="px-3 py-3 font-medium">Size</th>
                            <th class="px-3 py-3 font-medium">Status</th>
                            <th class="px-5 py-3 text-right font-medium">
                                Actions
                            </th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100">
                        <tr
                            v-for="database in databases"
                            :key="database.id"
                            class="transition hover:bg-slate-50/70"
                        >
                            <td class="px-5 py-3">
                                <p class="font-mono text-[12.5px] font-medium text-slate-900">
                                    {{ database.name }}
                                </p>
                                <p class="mt-0.5 text-[11px] text-slate-400">
                                    created {{ database.createdAt ?? '—' }}
                                </p>
                            </td>
                            <td class="px-3 py-3">
                                <span
                                    class="rounded-md bg-slate-100 px-2 py-1 text-[11px] font-medium text-slate-600"
                                >
                                    {{ database.engineLabel }}
                                </span>
                            </td>
                            <td
                                class="hidden px-3 py-3 font-mono text-[11.5px] text-slate-500 sm:table-cell"
                            >
                                {{ database.username }}
                            </td>
                            <td
                                class="hidden px-3 py-3 font-mono text-[11.5px] text-slate-500 md:table-cell"
                            >
                                {{ database.charset }}
                            </td>
                            <td class="px-3 py-3 text-[12px] text-slate-600">
                                {{ formatMegabytes(database.sizeMb) }}
                            </td>
                            <td class="px-3 py-3">
                                <StatusBadge
                                    :status="database.status"
                                    :label="database.statusLabel"
                                />
                            </td>
                            <td class="px-5 py-3">
                                <div class="flex items-center justify-end gap-1">
                                    <button
                                        type="button"
                                        class="rounded-lg p-1.5 text-slate-400 transition hover:bg-slate-100 hover:text-slate-700"
                                        title="Edit database"
                                        @click="openEdit(database)"
                                    >
                                        <Icon name="pencil" :size="15" />
                                    </button>
                                    <button
                                        type="button"
                                        class="rounded-lg p-1.5 text-slate-400 transition hover:bg-rose-50 hover:text-rose-600"
                                        title="Drop database"
                                        @click="remove(database)"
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
                    <Icon name="database" :size="20" />
                </span>
                <div>
                    <p class="text-[13px] font-medium text-slate-700">
                        No databases provisioned
                    </p>
                    <p class="mt-0.5 text-[12px] text-slate-500">
                        Create a database on the engine the installed stack
                        provides.
                    </p>
                </div>
                <button
                    type="button"
                    class="inline-flex items-center gap-1.5 rounded-lg bg-slate-900 px-3 py-1.5 text-[12px] font-medium text-white hover:bg-slate-800"
                    @click="openCreate"
                >
                    <Icon name="plus" :size="13" />
                    Create database
                </button>
            </div>
        </section>

        <Modal
            :open="modalOpen"
            :title="editing ? `Edit ${editing.name}` : 'New database'"
            description="Pick the engine, charset and credentials for this database."
            @close="closeModal"
        >
            <form class="space-y-4" @submit.prevent="submit">
                <div class="grid gap-4 sm:grid-cols-2">
                    <FormField
                        label="Database name"
                        :error="form.errors.name"
                        hint="letters, numbers, underscore"
                    >
                        <input
                            v-model="form.name"
                            type="text"
                            :class="inputClass"
                            placeholder="app_production"
                            autocomplete="off"
                            @blur="suggestUsername"
                        />
                    </FormField>
                    <FormField
                        label="Database user"
                        :error="form.errors.username"
                    >
                        <input
                            v-model="form.username"
                            type="text"
                            :class="inputClass"
                            placeholder="app_user"
                            autocomplete="off"
                        />
                    </FormField>
                </div>

                <div>
                    <p class="mb-1.5 text-[13px] font-medium text-slate-700">
                        Engine
                    </p>
                    <div class="grid gap-2 sm:grid-cols-2">
                        <label
                            v-for="engine in engines"
                            :key="engine.value"
                            class="cursor-pointer rounded-xl border p-3 transition"
                            :class="
                                form.engine === engine.value
                                    ? 'border-indigo-500 bg-indigo-50/60 ring-1 ring-indigo-500/20'
                                    : 'border-slate-200 hover:border-slate-300 hover:bg-slate-50/60'
                            "
                        >
                            <input
                                v-model="form.engine"
                                type="radio"
                                class="sr-only"
                                :value="engine.value"
                            />
                            <div class="flex items-center justify-between">
                                <span class="text-[12.5px] font-medium text-slate-800">
                                    {{ engine.label }}
                                </span>
                                <span
                                    class="font-mono text-[10.5px] text-slate-400"
                                >
                                    :{{ engine.port }}
                                </span>
                            </div>
                            <p class="mt-1 text-[11px] leading-4 text-slate-500">
                                {{ engine.tagline }}
                            </p>
                        </label>
                    </div>
                </div>

                <div class="grid gap-4 sm:grid-cols-2">
                    <FormField label="Charset" :error="form.errors.charset">
                        <select v-model="form.charset" :class="inputClass">
                            <option
                                v-for="charset in charsets"
                                :key="charset"
                                :value="charset"
                            >
                                {{ charset }}
                            </option>
                        </select>
                    </FormField>
                    <FormField label="Status" :error="form.errors.status">
                        <select v-model="form.status" :class="inputClass">
                            <option value="active">Active</option>
                            <option value="suspended">Suspended</option>
                        </select>
                    </FormField>
                </div>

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
                        {{ editing ? 'Save changes' : 'Create database' }}
                    </button>
                </div>
            </form>
        </Modal>
    </AppLayout>
</template>
