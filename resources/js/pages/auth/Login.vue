<script setup lang="ts">
import { Head, useForm } from '@inertiajs/vue3';
import FormField from '@/components/ui/FormField.vue';
import type { BrandingProps } from '@/types/panel';

const props = defineProps<{
    branding?: BrandingProps;
}>();

const company = props.branding?.company || 'FreeNetly';

const form = useForm({
    email: '',
    password: '',
    remember: false,
});

const inputClass =
    'w-full rounded-lg border border-slate-300 bg-white px-3 py-2 text-[13px] text-slate-900 shadow-sm outline-none transition placeholder:text-slate-400 focus:border-[#2a87ba] focus:ring-2 focus:ring-[#2a87ba]/20';

function submit(): void {
    form.post('/login', {
        onFinish: () => form.reset('password'),
    });
}
</script>

<template>
    <Head title="Sign in" />

    <div
        class="flex min-h-screen items-center justify-center bg-gradient-to-b from-[#e4eef5] to-[#cfdee9] px-4 py-10"
    >
        <div class="w-full max-w-[380px]">
            <div class="mb-5 flex items-center justify-center gap-2.5">
                <svg viewBox="0 0 44 44" class="h-10 w-10" aria-hidden="true">
                    <g
                        fill="none"
                        stroke="#156c9b"
                        stroke-width="3.4"
                        stroke-linecap="round"
                        stroke-linejoin="round"
                    >
                        <path d="M9 18.5l13-9 13 9" />
                        <path d="M9 27l13 9 13-9" />
                    </g>
                    <path
                        d="M9 22.75l13-9 13 9"
                        fill="none"
                        stroke="#3d9ccd"
                        stroke-width="3.4"
                        stroke-linecap="round"
                        stroke-linejoin="round"
                    />
                </svg>
                <span class="leading-none">
                    <span class="block text-[21px] font-bold tracking-tight text-[#1d3d52]">
                        {{ company }}
                    </span>
                    <span class="mt-1 block text-[10px] font-medium tracking-[0.09em] text-[#5b7d92] uppercase">
                        web control panel
                    </span>
                </span>
            </div>

            <form
                class="overflow-hidden rounded-lg border border-[#c9d4de] bg-white shadow-[0_4px_16px_rgba(15,40,60,0.12)]"
                @submit.prevent="submit"
            >
                <header
                    class="border-b border-[#2078a8] bg-gradient-to-b from-[#3d9ccd] to-[#2a87ba] px-5 py-3"
                >
                    <h1 class="text-[14px] font-semibold text-white">Sign in to your account</h1>
                    <p class="mt-0.5 text-[11.5px] text-[#d6eefd]">
                        Use the account your administrator gave you.
                    </p>
                </header>

                <div class="space-y-4 px-5 py-5">
                    <FormField label="E-mail or username" :error="form.errors.email">
                        <input
                            v-model="form.email"
                            type="text"
                            :class="inputClass"
                            placeholder="you@example.com or username"
                            autocomplete="username"
                            autofocus
                        />
                    </FormField>

                    <FormField label="Password" :error="form.errors.password">
                        <input
                            v-model="form.password"
                            type="password"
                            :class="inputClass"
                            placeholder="••••••••"
                            autocomplete="current-password"
                        />
                    </FormField>

                    <label class="flex items-center gap-2 text-[12.5px] text-slate-600">
                        <input
                            v-model="form.remember"
                            type="checkbox"
                            class="h-3.5 w-3.5 rounded border-slate-300 text-[#2a87ba] focus:ring-[#2a87ba]"
                        />
                        Keep me signed in
                    </label>

                    <button
                        type="submit"
                        :disabled="form.processing"
                        class="w-full rounded border border-[#1d6f9d] bg-gradient-to-b from-[#3d9ccd] to-[#2a87ba] px-3 py-2 text-[13px] font-semibold text-white shadow-sm transition hover:from-[#46a6d7] hover:to-[#2f91c5] disabled:opacity-60"
                    >
                        {{ form.processing ? 'Signing in…' : 'Sign in' }}
                    </button>
                </div>
            </form>

            <p class="mt-4 text-center text-[11.5px] text-slate-500">
                Forgot your password?
                <a href="/forgot-password" class="font-medium text-[#1b7fb8] hover:underline">
                    Ask for a link by e-mail
                </a>
            </p>

            <p class="mt-2 text-center text-[11.5px] text-slate-500">
                The installer stays open at
                <a href="/installer" class="font-medium text-[#1b7fb8] hover:underline">
                    /installer
                </a>
                with its own token.
            </p>
        </div>
    </div>
</template>
