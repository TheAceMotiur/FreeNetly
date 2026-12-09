<script setup lang="ts">
import { Link } from '@inertiajs/vue3';
import Icon from '@/components/ui/Icon.vue';

defineProps<{
    label: string;
    value: number | string;
    hint: string;
    icon: string;
    href: string;
}>();
</script>

<template>
    <Link
        :href="href"
        class="group rounded-2xl border border-slate-200 bg-white p-5 shadow-sm transition hover:-translate-y-0.5 hover:border-slate-300 hover:shadow-md"
    >
        <div class="flex items-start justify-between">
            <span
                class="flex h-9 w-9 items-center justify-center rounded-xl bg-slate-100 text-slate-600 transition group-hover:bg-indigo-50 group-hover:text-indigo-600"
            >
                <Icon :name="icon" :size="17" />
            </span>
            <Icon
                name="arrow"
                :size="15"
                class="text-slate-300 transition group-hover:translate-x-0.5 group-hover:text-slate-400"
            />
        </div>
        <p class="mt-4 text-2xl font-semibold tracking-tight text-slate-900">
            {{ value }}
        </p>
        <p class="text-[13px] font-medium text-slate-600">{{ label }}</p>
        <p class="mt-1 text-[11px] text-slate-400">{{ hint }}</p>
    </Link>
</template>
