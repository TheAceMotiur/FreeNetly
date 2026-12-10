<script setup lang="ts">
import { useForm } from '@inertiajs/vue3';
import FormField from '@/components/ui/FormField.vue';
import Icon from '@/components/ui/Icon.vue';
import ToggleSwitch from '@/components/ui/ToggleSwitch.vue';
import { store as storeWebsite, update as updateWebsite } from '@/routes/websites';
import type { AccountOption, StatusKey, WebsiteRow } from '@/types/panel';

const props = defineProps<{
    site: WebsiteRow | null;
    phpVersions: string[];
    defaults: {
        port: number;
        phpVersion: string;
        status: StatusKey;
    };
    accounts?: AccountOption[];
}>();

const emit = defineEmits<{ close: [] }>();

interface WebsiteForm {
    domain: string;
    document_root: string;
    php_version: string;
    port: number;
    ssl_enabled: boolean;
    force_https: boolean;
    gzip_enabled: boolean;
    status: StatusKey;
    owner: string;
    user_id: number | null;
    notes: string;
}

const inputClass =
    'w-full rounded-xl border border-slate-300 bg-white px-3 py-2 text-[13px] text-slate-900 shadow-sm outline-none transition placeholder:text-slate-400 focus:border-indigo-500 focus:ring-2 focus:ring-indigo-500/20';

function initialValues(): WebsiteForm {
    if (props.site) {
        return {
            domain: props.site.domain,
            document_root: props.site.documentRoot,
            php_version: props.site.phpVersion,
            port: props.site.port,
            ssl_enabled: props.site.sslEnabled,
            force_https: props.site.forceHttps,
            gzip_enabled: props.site.gzipEnabled,
            status: props.site.status,
            owner: props.site.owner ?? '',
            user_id: props.site.userId,
            notes: props.site.notes ?? '',
        };
    }

    return {
        domain: '',
        document_root: '',
        php_version: props.defaults.phpVersion,
        port: props.defaults.port,
        ssl_enabled: true,
        force_https: true,
        gzip_enabled: true,
        status: props.defaults.status,
        owner: '',
        user_id: null,
        notes: '',
    };
}

const form = useForm<WebsiteForm>(initialValues());

function suggestDocumentRoot(): void {
    const domain = form.domain.trim().toLowerCase() || 'example.com';
    const account = props.accounts?.find((item) => item.id === form.user_id);
    const home = account?.username ? `/home/${account.username}` : '/var/www';

    form.document_root = `${home}/${domain}/public_html`;
}

function submit(): void {
    const options = {
        preserveScroll: true,
        onSuccess: () => emit('close'),
    };

    if (props.site) {
        form.put(updateWebsite(props.site.id).url, options);
    } else {
        form.post(storeWebsite().url, options);
    }
}
</script>

<template>
    <form class="space-y-4" @submit.prevent="submit">
        <div class="grid gap-4 sm:grid-cols-2">
            <FormField
                label="Domain"
                :error="form.errors.domain"
                hint="no scheme or path"
            >
                <input
                    v-model="form.domain"
                    type="text"
                    :class="inputClass"
                    placeholder="example.com"
                    autocomplete="off"
                />
            </FormField>
            <FormField label="Owner" :error="form.errors.owner" hint="optional">
                <input
                    v-model="form.owner"
                    type="text"
                    :class="inputClass"
                    placeholder="Client or team"
                    autocomplete="off"
                />
            </FormField>
        </div>

        <FormField
            v-if="accounts && accounts.length > 0"
            label="Account"
            :error="form.errors.user_id"
            hint="who may manage this site"
        >
            <select v-model="form.user_id" :class="inputClass">
                <option :value="null">Keep the current owner</option>
                <option v-for="account in accounts" :key="account.id" :value="account.id">
                    {{ account.name }} — {{ account.email }}
                </option>
            </select>
        </FormField>

        <FormField
            label="Document root"
            :error="form.errors.document_root"
            hint="absolute path"
        >
            <div class="flex gap-2">
                <input
                    v-model="form.document_root"
                    type="text"
                    :class="inputClass"
                    placeholder="/var/www/example.com/public_html"
                    autocomplete="off"
                />
                <button
                    type="button"
                    class="shrink-0 rounded-xl border border-slate-300 px-2.5 text-[11.5px] font-medium text-slate-600 transition hover:border-slate-400 hover:bg-slate-50"
                    @click="suggestDocumentRoot"
                >
                    Suggest
                </button>
            </div>
        </FormField>

        <div class="grid gap-4 sm:grid-cols-3">
            <FormField label="PHP version" :error="form.errors.php_version">
                <select v-model="form.php_version" :class="inputClass">
                    <option
                        v-for="version in phpVersions"
                        :key="version"
                        :value="version"
                    >
                        PHP {{ version }}
                    </option>
                </select>
            </FormField>
            <FormField label="Port" :error="form.errors.port">
                <input
                    v-model.number="form.port"
                    type="number"
                    min="1"
                    max="65535"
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

        <div class="grid gap-2 sm:grid-cols-3">
            <ToggleSwitch
                v-model="form.ssl_enabled"
                label="SSL / TLS"
                description="Let's Encrypt certificate"
            />
            <ToggleSwitch
                v-model="form.force_https"
                label="Force HTTPS"
                description="301 redirect from HTTP"
            />
            <ToggleSwitch
                v-model="form.gzip_enabled"
                label="Compression"
                description="Gzip text responses"
            />
        </div>

        <FormField label="Notes" :error="form.errors.notes" hint="optional">
            <textarea
                v-model="form.notes"
                rows="2"
                :class="inputClass"
                placeholder="Anything the next admin should know"
            />
        </FormField>

        <div class="flex items-center justify-end gap-2 pt-1">
            <button
                type="button"
                class="rounded-xl border border-slate-300 px-3.5 py-2 text-[13px] font-medium text-slate-600 transition hover:bg-slate-50"
                @click="emit('close')"
            >
                Cancel
            </button>
            <button
                type="submit"
                :disabled="form.processing"
                class="inline-flex items-center gap-1.5 rounded-xl bg-slate-900 px-4 py-2 text-[13px] font-medium text-white shadow-sm transition hover:bg-slate-800 disabled:opacity-60"
            >
                <Icon :name="site ? 'check' : 'plus'" :size="14" />
                {{ site ? 'Save changes' : 'Create website' }}
            </button>
        </div>
    </form>
</template>
