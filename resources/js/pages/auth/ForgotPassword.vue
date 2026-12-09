<script setup lang="ts">
import { Head, Link, useForm } from '@inertiajs/vue3';
import FormField from '@/components/ui/FormField.vue';

const form = useForm({
    email: '',
});

const inputClass =
    'w-full rounded-lg border border-slate-300 bg-white px-3 py-2 text-[13px] text-slate-900 shadow-sm outline-none transition placeholder:text-slate-400 focus:border-[#2a87ba] focus:ring-2 focus:ring-[#2a87ba]/20';

function submit(): void {
    form.post('/forgot-password');
}
</script>

<template>
    <Head title="Forgot password" />

    <div class="flex min-h-screen items-center justify-center bg-gradient-to-b from-[#e4eef5] to-[#cfdee9] px-4 py-10">
        <div class="w-full max-w-[380px]">
            <form
                class="overflow-hidden rounded-lg border border-[#c9d4de] bg-white shadow-[0_4px_16px_rgba(15,40,60,0.12)]"
                @submit.prevent="submit"
            >
                <header class="border-b border-[#2078a8] bg-gradient-to-b from-[#3d9ccd] to-[#2a87ba] px-5 py-3">
                    <h1 class="text-[14px] font-semibold text-white">Choose a new password</h1>
                    <p class="mt-0.5 text-[11.5px] text-[#d6eefd]">
                        Give the e-mail address of your account. A link comes to it.
                    </p>
                </header>

                <div class="space-y-4 px-5 py-5">
                    <FormField label="E-mail" :error="form.errors.email">
                        <input
                            v-model="form.email"
                            type="email"
                            :class="inputClass"
                            placeholder="you@example.com"
                            autocomplete="username"
                            autofocus
                        />
                    </FormField>

                    <button
                        type="submit"
                        :disabled="form.processing"
                        class="w-full rounded border border-[#1d6f9d] bg-gradient-to-b from-[#3d9ccd] to-[#2a87ba] px-3 py-2 text-[13px] font-semibold text-white shadow-sm transition hover:from-[#46a6d7] hover:to-[#2f91c5] disabled:opacity-60"
                    >
                        {{ form.processing ? 'Sending…' : 'Send the link' }}
                    </button>

                    <Link href="/login" class="block text-center text-[11.5px] text-[#1b7fb8] hover:underline">
                        Back to sign in
                    </Link>
                </div>
            </form>
        </div>
    </div>
</template>
