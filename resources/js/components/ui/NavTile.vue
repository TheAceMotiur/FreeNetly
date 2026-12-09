<script setup lang="ts">
import { Link } from '@inertiajs/vue3';
import { computed } from 'vue';
import Icon from '@/components/ui/Icon.vue';

type TileTone = 'blue' | 'teal' | 'indigo' | 'amber' | 'green' | 'rose' | 'slate';

const props = withDefaults(
    defineProps<{
        href: string;
        label: string;
        icon: string;
        tone?: TileTone;
    }>(),
    { tone: 'blue' },
);

const tones: Record<TileTone, string> = {
    blue: 'border-[#bcd9ec] bg-gradient-to-b from-[#eaf5fc] to-[#d5ecfa] text-[#1f7fb8]',
    teal: 'border-[#bee4e0] bg-gradient-to-b from-[#ebfaf7] to-[#d8f2ed] text-[#16867d]',
    indigo:
        'border-[#cdd5f4] bg-gradient-to-b from-[#eef1fd] to-[#e0e6fb] text-[#4a5fc1]',
    amber: 'border-[#f0ddb8] bg-gradient-to-b from-[#fdf6e7] to-[#faedd0] text-[#b3771a]',
    green: 'border-[#c5e5c9] bg-gradient-to-b from-[#eef9ef] to-[#ddf2e0] text-[#2f8b45]',
    rose: 'border-[#f2cdd4] bg-gradient-to-b from-[#fdf0f2] to-[#fae0e5] text-[#bf4a62]',
    slate: 'border-[#d5dbe2] bg-gradient-to-b from-[#f5f7f9] to-[#e9edf1] text-[#556575]',
};

const tileClass = computed(() => tones[props.tone]);
</script>

<template>
    <Link
        :href="href"
        class="group flex flex-col items-center gap-2 rounded-md px-2 py-2.5 text-center transition hover:bg-slate-50"
    >
        <span
            class="flex h-14 w-14 items-center justify-center rounded-xl border shadow-[0_1px_2px_rgba(15,40,60,0.08)] transition group-hover:-translate-y-0.5 group-hover:shadow-[0_4px_10px_rgba(15,40,60,0.12)]"
            :class="tileClass"
        >
            <Icon :name="icon" :size="26" />
        </span>
        <span
            class="max-w-[104px] text-[12px] leading-4 font-medium text-slate-600 transition group-hover:text-[#1b7fb8]"
        >
            {{ label }}
        </span>
    </Link>
</template>
