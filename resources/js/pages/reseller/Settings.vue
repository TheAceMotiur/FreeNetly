<script setup lang="ts">
import { useForm } from '@inertiajs/vue3';
import FormField from '@/components/ui/FormField.vue';
import PanelSection from '@/components/ui/PanelSection.vue';
import AppLayout from '@/layouts/AppLayout.vue';

const props = defineProps<{
    settings: {
        companyName: string | null;
        supportEmail: string | null;
        brandColor: string;
        panelDomain: string | null;
        ns1: string | null;
        ns2: string | null;
    };
    panelDomainHint: string;
}>();

const inputClass =
    'w-full rounded-lg border border-slate-300 bg-white px-3 py-2 text-[13px] text-slate-900 shadow-sm outline-none transition placeholder:text-slate-400 focus:border-[#2a87ba] focus:ring-2 focus:ring-[#2a87ba]/20';

const form = useForm({
    company_name: props.settings.companyName ?? '',
    support_email: props.settings.supportEmail ?? '',
    brand_color: props.settings.brandColor,
    panel_domain: props.settings.panelDomain ?? '',
    ns1: props.settings.ns1 ?? '',
    ns2: props.settings.ns2 ?? '',
});

function save(): void {
    form.put('/reseller/settings', { preserveScroll: true });
}
</script>

<template>
    <AppLayout
        title="Reseller settings"
        subtitle="Your company name, support address, colour, panel domain and nameservers."
    >
        <PanelSection title="Branding">
            <form class="space-y-4" @submit.prevent="save">
                <div class="grid gap-4 sm:grid-cols-2">
                    <FormField label="Company name" :error="form.errors.company_name" hint="Shown on the sign-in page of your panel domain">
                        <input v-model="form.company_name" type="text" :class="inputClass" placeholder="Your Hosting Co." />
                    </FormField>
                    <FormField label="Support e-mail" :error="form.errors.support_email">
                        <input v-model="form.support_email" type="email" :class="inputClass" placeholder="support@yourhost.com" />
                    </FormField>
                    <FormField label="Brand colour" :error="form.errors.brand_color" hint="Six-digit colour, such as #0f766e">
                        <div class="flex gap-2">
                            <input v-model="form.brand_color" type="text" :class="inputClass" />
                            <span
                                class="mt-0.5 h-9 w-9 shrink-0 rounded border border-slate-300"
                                :style="{ backgroundColor: form.brand_color }"
                            />
                        </div>
                    </FormField>
                    <FormField
                        label="Panel domain"
                        :error="form.errors.panel_domain"
                        :hint="`Point a domain at this server. The host is ${panelDomainHint}.`"
                    >
                        <input v-model="form.panel_domain" type="text" :class="inputClass" placeholder="panel.yourhost.com" />
                    </FormField>
                    <FormField label="Nameserver 1" :error="form.errors.ns1" hint="Used in the DNS zones of your clients">
                        <input v-model="form.ns1" type="text" :class="inputClass" placeholder="ns1.yourhost.com" />
                    </FormField>
                    <FormField label="Nameserver 2" :error="form.errors.ns2">
                        <input v-model="form.ns2" type="text" :class="inputClass" placeholder="ns2.yourhost.com" />
                    </FormField>
                </div>

                <p class="text-[11.5px] text-slate-500">
                    A client who opens the panel on your panel domain sees your company name. Your
                    own clients, plans and limits stay the same.
                </p>

                <div class="flex justify-end">
                    <button
                        type="submit"
                        :disabled="form.processing"
                        class="rounded border border-[#1d6f9d] bg-gradient-to-b from-[#3d9ccd] to-[#2a87ba] px-3.5 py-2 text-[12.5px] font-semibold text-white shadow-sm transition hover:from-[#46a6d7] hover:to-[#2f91c5] disabled:opacity-60"
                    >
                        Save settings
                    </button>
                </div>
            </form>
        </PanelSection>
    </AppLayout>
</template>
