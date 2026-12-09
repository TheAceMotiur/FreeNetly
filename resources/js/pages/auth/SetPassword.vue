<script setup lang="ts">
import { Head, useForm, usePage } from '@inertiajs/vue3';
import FormField from '@/components/ui/FormField.vue';

defineProps<{
    name: string;
    email: string;
}>();

const page = usePage();

const form = useForm({
    password: '',
    password_confirmation: '',
});

const inputClass =
    'w-full rounded-lg border border-slate-300 bg-white px-3 py-2 text-[13px] text-slate-900 shadow-sm outline-none transition placeholder:text-slate-400 focus:border-[#2a87ba] focus:ring-2 focus:ring-[#2a87ba]/20';

function submit(): void {
    form.post(page.url, {
        onFinish: () => form.reset('password', 'password_confirmation'),
    });
}
</script>

<template>
    <Head title="Set a password" />

    <div
        class="flex min-h-screen items-center justify-center bg-gradient-to-b from-[#e4eef5] to-[#cfdee9] px-4 py-10"
    >
        <div class="w-full max-w-[420px]">
            <form
                class="overflow-hidden rounded-lg border border-[#c9d4de] bg-white shadow-[0_4px_16px_rgba(15,40,60,0.12)]"
                @submit.prevent="submit"
            >
                <header
                    class="border-b border-[#2078a8] bg-gradient-to-b from-[#3d9ccd] to-[#2a87ba] px-5 py-3"
                >
                    <h1 class="text-[14px] font-semibold text-white">Choose your password</h1>
                    <p class="mt-0.5 text-[11.5px] text-[#d6eefd]">
                        This link works once and expires three days after it was made.
                    </p>
                </header>

                <div class="space-y-4 px-5 py-5">
                    <div class="rounded border border-[#d8e0e7] bg-[#fbfcfd] px-3 py-2 text-[12.5px]">
                        <p class="font-medium text-slate-800">{{ name }}</p>
                        <p class="font-mono text-[11.5px] text-slate-500">{{ email }}</p>
                    </div>

                    <FormField label="New password" :error="form.errors.password" hint="8 characters or more">
                        <input
                            v-model="form.password"
                            type="password"
                            :class="inputClass"
                            autocomplete="new-password"
                            autofocus
                        />
                    </FormField>

                    <FormField label="Repeat password">
                        <input
                            v-model="form.password_confirmation"
                            type="password"
                            :class="inputClass"
                            autocomplete="new-password"
                        />
                    </FormField>

                    <button
                        type="submit"
                        :disabled="form.processing"
                        class="w-full rounded border border-[#1d6f9d] bg-gradient-to-b from-[#3d9ccd] to-[#2a87ba] px-3 py-2 text-[13px] font-semibold text-white shadow-sm transition hover:from-[#46a6d7] hover:to-[#2f91c5] disabled:opacity-60"
                    >
                        {{ form.processing ? 'Saving…' : 'Save password' }}
                    </button>
                </div>
            </form>
        </div>
    </div>
</template>
