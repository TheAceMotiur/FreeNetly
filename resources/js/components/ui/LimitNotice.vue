<script setup lang="ts">
import Icon from '@/components/ui/Icon.vue';
import type { LimitSummary } from '@/types/panel';

defineProps<{
    label: string;
    limit: LimitSummary;
}>();
</script>

<template>
    <div
        v-if="limit.state === 'warning' || limit.state === 'full'"
        class="mb-4 flex items-start gap-2 rounded-xl border px-3.5 py-2.5 text-[12.5px]"
        :class="
            limit.state === 'full'
                ? 'border-rose-200 bg-rose-50 text-rose-800'
                : 'border-amber-200 bg-amber-50 text-amber-800'
        "
    >
        <Icon name="alert" :size="15" class="mt-0.5" />
        <p v-if="limit.state === 'full'">
            This account is full for {{ label }}: {{ limit.used }} of {{ limit.limit }}. New items
            are blocked until you remove one or the administrator raises the limit.
        </p>
        <p v-else>
            {{ limit.used }} of {{ limit.limit }} {{ label }} used ({{ limit.percent }}%). The
            account is close to its limit.
        </p>
    </div>
</template>
