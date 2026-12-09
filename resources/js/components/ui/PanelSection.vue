<script setup lang="ts">
import { ref } from 'vue';
import Icon from '@/components/ui/Icon.vue';

const props = withDefaults(
    defineProps<{
        title: string;
        collapsible?: boolean;
        badge?: string;
    }>(),
    { collapsible: false, badge: undefined },
);

const open = ref(true);

function toggle(): void {
    if (props.collapsible) {
        open.value = !open.value;
    }
}
</script>

<template>
    <section
        class="overflow-hidden rounded-md border border-[#c9d4de] bg-white shadow-[0_1px_2px_rgba(15,40,60,0.06)]"
    >
        <header
            class="flex items-center justify-between gap-3 border-b border-[#2078a8] bg-gradient-to-b from-[#3d9ccd] to-[#2a87ba] px-4 py-2.5"
        >
            <div class="flex min-w-0 items-center gap-2">
                <h2
                    class="truncate text-[13.5px] font-semibold tracking-wide text-white drop-shadow-[0_1px_0_rgba(0,0,0,0.15)]"
                >
                    {{ title }}
                </h2>
                <span
                    v-if="badge"
                    class="rounded-full bg-white/20 px-2 py-0.5 text-[11px] font-medium text-white"
                >
                    {{ badge }}
                </span>
            </div>
            <button
                v-if="collapsible"
                type="button"
                class="rounded p-1 text-white/80 transition hover:bg-white/15 hover:text-white"
                :aria-label="open ? `Collapse ${title}` : `Expand ${title}`"
                :aria-expanded="open"
                @click="toggle"
            >
                <Icon
                    name="chevron"
                    :size="16"
                    class="transition-transform"
                    :class="open ? 'rotate-180' : ''"
                />
            </button>
        </header>
        <div v-show="open" class="px-4 py-4">
            <slot />
        </div>
    </section>
</template>
