<script setup lang="ts">
import { router, useForm } from '@inertiajs/vue3';
import { ref } from 'vue';
import FormField from '@/components/ui/FormField.vue';
import Icon from '@/components/ui/Icon.vue';
import PanelSection from '@/components/ui/PanelSection.vue';
import AppLayout from '@/layouts/AppLayout.vue';
import type { ApiTokenRow, WhmcsInfo } from '@/types/panel';

const props = defineProps<{
    tokens: ApiTokenRow[];
    abilities: string[];
    newToken: string | null;
    canUseWhm: boolean;
    canDownloadModule: boolean;
    whmcs: WhmcsInfo;
}>();

const inputClass =
    'w-full rounded-lg border border-slate-300 bg-white px-3 py-2 text-[13px] text-slate-900 shadow-sm outline-none transition placeholder:text-slate-400 focus:border-[#2a87ba] focus:ring-2 focus:ring-[#2a87ba]/20';

const form = useForm({
    name: '',
    abilities: ['accounts:read'] as string[],
    days: '90',
    ips: '',
});

const copied = ref<string | null>(null);

async function copy(value: string, key: string): Promise<void> {
    try {
        await navigator.clipboard.writeText(value);
        copied.value = key;
        window.setTimeout(() => {
            copied.value = null;
        }, 2000);
    } catch {
        copied.value = null;
    }
}

function toggleAbility(ability: string): void {
    form.abilities = form.abilities.includes(ability)
        ? form.abilities.filter((item) => item !== ability)
        : [...form.abilities, ability];
}

function submit(): void {
    form.post('/api-tokens', {
        preserveScroll: true,
        onSuccess: () => form.reset('name'),
    });
}

function revoke(token: ApiTokenRow): void {
    if (!window.confirm(`Remove the token ${token.name}? Any server that uses it stops working.`)) {
        return;
    }

    router.delete(`/api-tokens/${token.id}`, { preserveScroll: true });
}

function abilityText(token: ApiTokenRow): string {
    return token.abilities.length > 0 ? token.abilities.join(', ') : 'none';
}
</script>

<template>
    <AppLayout
        title="API tokens"
        subtitle="Tokens let a script or WHMCS use this panel without a browser sign-in. A token is shown once."
    >
        <div class="grid items-start gap-4 xl:grid-cols-[minmax(0,1fr)_380px]">
            <div class="space-y-4">
                <div
                    v-if="newToken"
                    class="rounded-md border border-emerald-300 bg-emerald-50 p-4"
                >
                    <p class="text-[12.5px] font-semibold text-emerald-900">
                        Your new token. Copy it now, it is not shown again.
                    </p>
                    <div class="mt-2 flex flex-col gap-2 sm:flex-row sm:items-start">
                        <code class="min-w-0 flex-1 rounded bg-white px-2.5 py-2 font-mono text-[11.5px] break-all text-slate-800 ring-1 ring-emerald-200">
                            {{ newToken }}
                        </code>
                        <button
                            type="button"
                            class="inline-flex shrink-0 items-center gap-1.5 rounded border border-emerald-600 bg-emerald-600 px-3 py-1.5 text-[12px] font-semibold text-white transition hover:bg-emerald-700"
                            @click="copy(newToken, 'new')"
                        >
                            <Icon :name="copied === 'new' ? 'check' : 'copy'" :size="13" />
                            {{ copied === 'new' ? 'Copied' : 'Copy token' }}
                        </button>
                    </div>
                </div>

                <PanelSection title="Create a token">
                    <form class="space-y-4" @submit.prevent="submit">
                        <div class="grid gap-4 sm:grid-cols-2">
                            <FormField label="Name" :error="form.errors.name" hint="For example WHMCS">
                                <input v-model="form.name" type="text" :class="inputClass" autocomplete="off" />
                            </FormField>
                            <FormField label="Days until it expires" :error="form.errors.days" hint="Empty means no expiry">
                                <input v-model="form.days" type="number" min="1" max="365" :class="inputClass" />
                            </FormField>
                        </div>

                        <FormField label="Allowed IP addresses" :error="form.errors.ips" hint="Optional. One per line or comma separated. Empty allows any address.">
                            <input v-model="form.ips" type="text" :class="inputClass" placeholder="203.0.113.10, 198.51.100.0/24" />
                        </FormField>

                        <FormField label="Abilities" :error="form.errors.abilities">
                            <div class="flex flex-wrap gap-3">
                                <label
                                    v-for="ability in abilities"
                                    :key="ability"
                                    class="flex items-center gap-2 rounded border border-slate-300 bg-white px-2.5 py-1.5 text-[12px] text-slate-700"
                                >
                                    <input
                                        type="checkbox"
                                        class="h-3.5 w-3.5 rounded border-slate-300 text-[#2a87ba]"
                                        :checked="form.abilities.includes(ability)"
                                        @change="toggleAbility(ability)"
                                    />
                                    <span class="font-mono text-[11.5px]">{{ ability }}</span>
                                </label>
                            </div>
                        </FormField>

                        <div class="flex justify-end">
                            <button
                                type="submit"
                                :disabled="form.processing || form.abilities.length === 0"
                                class="inline-flex items-center gap-1.5 rounded border border-[#1d6f9d] bg-gradient-to-b from-[#3d9ccd] to-[#2a87ba] px-3.5 py-2 text-[12.5px] font-semibold text-white shadow-sm transition hover:from-[#46a6d7] hover:to-[#2f91c5] disabled:opacity-60"
                            >
                                <Icon name="key" :size="14" />
                                Create token
                            </button>
                        </div>
                    </form>
                </PanelSection>

                <PanelSection title="Your tokens" :badge="`${tokens.length}`">
                    <div class="-mx-4 -my-4 overflow-x-auto">
                        <table class="w-full text-left text-[12.5px]">
                            <thead class="border-b border-[#e0e6ec] bg-[#f7f9fb] text-[11px] tracking-wide text-slate-500 uppercase">
                                <tr>
                                    <th class="px-4 py-2 font-semibold">Name</th>
                                    <th class="px-3 py-2 font-semibold">Abilities</th>
                                    <th class="px-3 py-2 font-semibold">Last used</th>
                                    <th class="px-3 py-2 font-semibold">Expires</th>
                                    <th class="px-4 py-2 text-right font-semibold">Actions</th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-[#eef1f4]">
                                <tr v-for="token in tokens" :key="token.id" class="hover:bg-[#f5f9fc]">
                                    <td class="px-4 py-2.5">
                                        <p class="font-medium text-slate-800">{{ token.name }}</p>
                                        <p class="text-[11px] text-slate-400">Created {{ token.createdAt }}</p>
                                    </td>
                                    <td class="px-3 py-2.5 font-mono text-[11px] text-slate-600">{{ abilityText(token) }}</td>
                                    <td class="px-3 py-2.5 text-slate-600">{{ token.lastUsed ?? 'Never' }}</td>
                                    <td class="px-3 py-2.5 text-slate-600">{{ token.expiresAt ?? 'No expiry' }}</td>
                                    <td class="px-4 py-2.5 text-right">
                                        <button
                                            type="button"
                                            class="rounded p-1.5 text-slate-400 transition hover:bg-rose-50 hover:text-rose-600"
                                            title="Remove this token"
                                            @click="revoke(token)"
                                        >
                                            <Icon name="trash" :size="15" />
                                        </button>
                                    </td>
                                </tr>
                            </tbody>
                        </table>

                        <p v-if="tokens.length === 0" class="px-4 py-8 text-center text-[12.5px] text-slate-500">
                            No token yet. Create one for WHMCS or a script.
                        </p>
                    </div>
                </PanelSection>
            </div>

            <div class="space-y-4">
                <PanelSection v-if="canUseWhm" title="WHMCS settings">
                    <p class="text-[12px] leading-5 text-slate-600">
                        In WHMCS, add a server with the <strong>cPanel</strong> module. Use these
                        values. The module speaks the WHM API this panel answers under
                        <span class="font-mono text-[11px]">/json-api</span>.
                    </p>
                    <dl class="mt-3 space-y-2 text-[12px]">
                        <div>
                            <dt class="text-slate-500">Hostname</dt>
                            <dd class="flex items-center justify-between gap-2">
                                <span class="font-mono text-[11.5px] text-slate-800">{{ whmcs.host }}</span>
                                <button type="button" class="text-slate-400 hover:text-slate-700" @click="copy(whmcs.host, 'host')">
                                    <Icon :name="copied === 'host' ? 'check' : 'copy'" :size="12" />
                                </button>
                            </dd>
                        </div>
                        <div>
                            <dt class="text-slate-500">Port and TLS</dt>
                            <dd class="font-mono text-[11.5px] text-slate-800">
                                {{ whmcs.port }} · {{ whmcs.secure ? 'HTTPS' : 'HTTP only, use HTTPS in production' }}
                            </dd>
                        </div>
                        <div>
                            <dt class="text-slate-500">Username</dt>
                            <dd class="font-mono text-[11.5px] text-slate-800">{{ whmcs.username }}</dd>
                        </div>
                        <div>
                            <dt class="text-slate-500">Access key</dt>
                            <dd class="text-[11.5px] text-slate-700">
                                {{ newToken ? 'Use the token above' : 'Create a token with the whm ability' }}
                            </dd>
                        </div>
                    </dl>
                    <p class="mt-3 rounded border border-amber-200 bg-amber-50 px-2.5 py-2 text-[11.5px] text-amber-800">
                        The cPanel module expects port 2087. Point it at the HTTPS port above instead;
                        this panel does not listen on 2087.
                    </p>
                    <a
                        v-if="canDownloadModule"
                        href="/admin/whmcs"
                        class="mt-3 inline-flex items-center gap-1.5 rounded border border-slate-300 bg-white px-3 py-1.5 text-[12px] font-medium text-slate-700 transition hover:bg-slate-50"
                    >
                        <Icon name="download" :size="13" />
                        Download the FreeNetly WHMCS module
                    </a>
                </PanelSection>

                <PanelSection title="REST API">
                    <p class="text-[12px] leading-5 text-slate-600">
                        The same token works with the REST API. Send it as a Bearer token.
                    </p>
                    <code class="mt-2 block rounded bg-[#0b1220] px-2.5 py-2 font-mono text-[11px] break-all text-slate-200">
                        curl -H "Authorization: Bearer TOKEN" {{ whmcs.endpoint.replace('/json-api', '/api/v1') }}/accounts
                    </code>
                    <ul class="mt-3 space-y-1 text-[11.5px] text-slate-600">
                        <li><span class="font-mono">GET /api/v1/ping</span> · is the panel up</li>
                        <li><span class="font-mono">GET /api/v1/me</span> · token owner and abilities</li>
                        <li><span class="font-mono">GET /api/v1/accounts</span> · your client accounts</li>
                        <li><span class="font-mono">POST /api/v1/accounts</span> · create one</li>
                        <li><span class="font-mono">POST /api/v1/accounts/&#123;id&#125;/suspend</span> · suspend</li>
                        <li><span class="font-mono">DELETE /api/v1/accounts/&#123;id&#125;</span> · terminate</li>
                    </ul>
                </PanelSection>
            </div>
        </div>
    </AppLayout>
</template>
