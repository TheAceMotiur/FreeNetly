<script setup lang="ts">
import { Head, useForm } from '@inertiajs/vue3';
import FormField from '@/components/ui/FormField.vue';

defineProps<{
    email: string;
}>();

const form = useForm({ code: '' });

const inputClass =
    'w-full rounded-lg border border-slate-300 bg-white px-3 py-2 text-[15px] tracking-[0.3em] text-slate-900 shadow-sm outline-none transition placeholder:text-slate-400 focus:border-[#2a87ba] focus:ring-2 focus:ring-[#2a87ba]/20';

function submit(): void {
    form.post('/login/two-factor');
}
</script>

<template>
    <Head title="Two-factor code" />

    <div class="flex min-h-screen items-center justify-center bg-gradient-to-b from-[#e4eef5] to-[#cfdee9] px-4 py-10">
        <div class="w-full max-w-[380px]">
            <form
                class="overflow-hidden rounded-lg border border-[#c9d4de] bg-white shadow-[0_4px_16px_rgba(15,40,60,0.12)]"
                @submit.prevent="submit"
            >
                <header class="border-b border-[#2078a8] bg-gradient-to-b from-[#3d9ccd] to-[#2a87ba] px-5 py-3">
                    <h1 class="text-[14px] font-semibold text-white">Two-factor code</h1>
                    <p class="mt-0.5 text-[11.5px] text-[#d6eefd]">The password was correct. Enter the code for {{ email }}.</p>
                </header>

                <div class="space-y-4 px-5 py-5">
                    <FormField label="Six-digit code" :error="form.errors.code" hint="Or one of your recovery codes">
                        <input
                            v-model="form.code"
                            type="text"
                            inputmode="numeric"
                            autocomplete="one-time-code"
                            :class="inputClass"
                            placeholder="000000"
                            autofocus
                        />
                    </FormField>

                    <button
                        type="submit"
                        :disabled="form.processing"
                        class="w-full rounded border border-[#1d6f9d] bg-gradient-to-b from-[#3d9ccd] to-[#2a87ba] px-3 py-2 text-[13px] font-semibold text-white shadow-sm transition hover:from-[#46a6d7] hover:to-[#2f91c5] disabled:opacity-60"
                    >
                        {{ form.processing ? 'Checking…' : 'Continue' }}
                    </button>

                    <p class="text-center text-[11.5px] text-slate-500">
                        No authenticator? Ask the administrator for help. The panel does not send mail.
                    </p>
                </div>
            </form>
        </div>
    </div>
</template>
