<script setup lang="ts">
defineProps<{
    label: string;
    description?: string;
}>();

const model = defineModel<boolean>({ required: true });
</script>

<template>
    <div
        class="flex items-center justify-between gap-4 rounded-xl border border-slate-200 bg-white px-3.5 py-2.5"
    >
        <span class="min-w-0">
            <span class="block text-[13px] font-medium text-slate-700">
                {{ label }}
            </span>
            <span v-if="description" class="mt-0.5 block text-[11px] text-slate-400">
                {{ description }}
            </span>
        </span>
        <button
            type="button"
            role="switch"
            :aria-checked="model"
            :aria-label="label"
            class="relative inline-flex h-5 w-9 shrink-0 items-center rounded-full transition"
            :class="model ? 'bg-indigo-600' : 'bg-slate-300'"
            @click="model = !model"
        >
            <span
                class="inline-block h-4 w-4 rounded-full bg-white shadow transition"
                :class="model ? 'translate-x-4.5' : 'translate-x-0.5'"
            />
        </button>
    </div>
</template>
