<script setup lang="ts">
import { onBeforeUnmount, watch } from 'vue';
import Icon from '@/components/ui/Icon.vue';

const props = defineProps<{
    open: boolean;
    title: string;
    description?: string;
    wide?: boolean;
}>();

const emit = defineEmits<{ close: [] }>();

function handleKey(event: KeyboardEvent) {
    if (event.key === 'Escape') {
        emit('close');
    }
}

watch(
    () => props.open,
    (open) => {
        document.body.style.overflow = open ? 'hidden' : '';

        if (open) {
            window.addEventListener('keydown', handleKey);
        } else {
            window.removeEventListener('keydown', handleKey);
        }
    },
    { immediate: true },
);

onBeforeUnmount(() => {
    document.body.style.overflow = '';
    window.removeEventListener('keydown', handleKey);
});
</script>

<template>
    <Teleport to="body">
        <Transition
            enter-active-class="transition duration-150 ease-out"
            enter-from-class="opacity-0"
            leave-active-class="transition duration-150 ease-in"
            leave-to-class="opacity-0"
        >
            <div
                v-if="open"
                class="fixed inset-0 z-50 flex items-end justify-center bg-slate-950/50 p-4 backdrop-blur-sm sm:items-center"
                @click.self="emit('close')"
            >
                <div
                    class="max-h-[92vh] w-full overflow-y-auto rounded-2xl bg-white shadow-2xl ring-1 ring-slate-900/10"
                    :class="wide ? 'sm:max-w-3xl' : 'sm:max-w-xl'"
                >
                    <div
                        class="sticky top-0 z-10 flex items-start justify-between gap-4 border-b border-slate-200 bg-white px-6 py-4"
                    >
                        <div>
                            <h2 class="text-base font-semibold text-slate-900">
                                {{ title }}
                            </h2>
                            <p
                                v-if="description"
                                class="mt-0.5 text-xs text-slate-500"
                            >
                                {{ description }}
                            </p>
                        </div>
                        <button
                            type="button"
                            class="rounded-lg p-1.5 text-slate-400 transition hover:bg-slate-100 hover:text-slate-600"
                            aria-label="Close dialog"
                            @click="emit('close')"
                        >
                            <Icon name="x" :size="18" />
                        </button>
                    </div>
                    <div class="px-6 py-5">
                        <slot />
                    </div>
                    <div
                        v-if="$slots.footer"
                        class="sticky bottom-0 flex items-center justify-end gap-2 border-t border-slate-200 bg-slate-50/80 px-6 py-4 backdrop-blur"
                    >
                        <slot name="footer" />
                    </div>
                </div>
            </div>
        </Transition>
    </Teleport>
</template>
