<script setup lang="ts">
import { computed } from 'vue';

const props = withDefaults(defineProps<{ name: string; size?: number }>(), {
    size: 18,
});

const icons: Record<string, string[]> = {
    grid: ['M4 4h6v6H4z', 'M14 4h6v6h-6z', 'M4 14h6v6H4z', 'M14 14h6v6h-6z'],
    globe: [
        'M12 21a9 9 0 1 0 0-18 9 9 0 0 0 0 18z',
        'M3.5 9h17',
        'M3.5 15h17',
        'M12 3c-2.6 2.7-2.6 15.3 0 18',
        'M12 3c2.6 2.7 2.6 15.3 0 18',
    ],
    database: [
        'M4 6c0-1.66 3.58-3 8-3s8 1.34 8 3-3.58 3-8 3-8-1.34-8-3z',
        'M4 6v6c0 1.66 3.58 3 8 3s8-1.34 8-3V6',
        'M4 12v6c0 1.66 3.58 3 8 3s8-1.34 8-3v-6',
    ],
    mail: ['M3.5 6.5h17v11h-17z', 'M3.5 7l8.5 6 8.5-6'],
    folder: [
        'M3 7.5A1.5 1.5 0 0 1 4.5 6H9l2 2.5h8.5A1.5 1.5 0 0 1 21 10v7.5a1.5 1.5 0 0 1-1.5 1.5h-15A1.5 1.5 0 0 1 3 17.5z',
    ],
    server: ['M4 5h16v5H4z', 'M4 14h16v5H4z', 'M7.5 7.5h.01', 'M7.5 16.5h.01'],
    plus: ['M12 5v14', 'M5 12h14'],
    pencil: ['M4 20h4l10.5-10.5a2.12 2.12 0 0 0-3-3L5 17z', 'M14.5 6.5l3 3'],
    trash: ['M4 7h16', 'M9.5 7V4.5h5V7', 'M6.5 7l.9 12.5h9.2L17.5 7'],
    'credit-card': ['M3 6h18v12H3z', 'M3 10h18', 'M7 15h4'],
    book: ['M5 4h9a3 3 0 013 3v13H8a3 3 0 01-3-3z', 'M17 7h2v13h-2'],
    copy: ['M8.5 8.5h11v11h-11z', 'M5.5 15.5V4.5h11'],
    check: ['M5 12.5l4.5 4.5L19 6.5'],
    x: ['M6 6l12 12', 'M18 6L6 18'],
    menu: ['M4 7h16', 'M4 12h16', 'M4 17h16'],
    shield: [
        'M12 3l8 3v5.5c0 4.8-3.4 8.2-8 9.5-4.6-1.3-8-4.7-8-9.5V6z',
        'M9 12l2 2 4-4',
    ],
    bolt: ['M13 3L5 14h5l-1 7 8-11h-5z'],
    code: ['M9 8l-4 4 4 4', 'M15 8l4 4-4 4'],
    external: [
        'M14 4h6v6',
        'M20 4l-9 9',
        'M18 14v5a1 1 0 0 1-1 1H5a1 1 0 0 1-1-1V7a1 1 0 0 1 1-1h5',
    ],
    lock: ['M7.5 11V8.5a4.5 4.5 0 0 1 9 0V11', 'M5.5 11h13v9.5h-13z'],
    clock: ['M12 21a9 9 0 1 0 0-18 9 9 0 0 0 0 18z', 'M12 7.5V12l3 2'],
    search: ['M11 18a7 7 0 1 0 0-14 7 7 0 0 0 0 14z', 'M20 20l-4-4'],
    layers: ['M12 3l8 4.5-8 4.5-8-4.5z', 'M4 12l8 4.5 8-4.5', 'M4 16.5L12 21l8-4.5'],
    terminal: ['M4 5h16v14H4z', 'M8 10l2.5 2.5L8 15', 'M13 15h4'],
    arrow: ['M5 12h14', 'M13 6l6 6-6 6'],
    chevron: ['M6 9l6 6 6-6'],
    redirect: ['M5 7h9a4 4 0 0 1 0 8H9', 'M8 4L5 7l3 3', 'M20 15l-3 3 3 3'],
    reply: ['M9 7L4 12l5 5', 'M4 12h9a5 5 0 0 1 5 5v1'],
    filter: ['M4 5h16l-6.5 7.5V19l-3-1.5v-5z'],
    backup: [
        'M4 7.5A2.5 2.5 0 0 1 6.5 5H12l2 2.5h3.5A2.5 2.5 0 0 1 20 10v7.5A2.5 2.5 0 0 1 17.5 20h-11A2.5 2.5 0 0 1 4 17.5z',
        'M12 10.5v6',
        'M9.5 14l2.5 2.5L14.5 14',
    ],
    file: ['M6 3.5h7l4.5 4.5V20.5H6z', 'M13 3.5V8h4.5'],
    alert: ['M12 4l8.5 15h-17z', 'M12 10v4', 'M12 16.5h.01'],
    hdd: ['M3.5 6.5h17v11h-17z', 'M6.5 10.5h5', 'M6.5 14h3', 'M17 12.5h.01'],
    transfer: ['M4 8h13', 'M14 5l3 3-3 3', 'M20 16H7', 'M10 13l-3 3 3 3'],
    settings: ['M12 15.5a3.5 3.5 0 1 0 0-7 3.5 3.5 0 0 0 0 7z', 'M4 12h2', 'M18 12h2', 'M12 4v2', 'M12 18v2'],
    play: ['M8 5l11 7-11 7z'],
    download: ['M12 4v11', 'M7.5 11L12 15.5 16.5 11', 'M5 20h14'],
    upload: ['M12 20V9', 'M7.5 13L12 8.5 16.5 13', 'M5 4h14'],
    'arrow-left': ['M19 12H5', 'M11 6l-6 6 6 6'],
    key: ['M15 4a5 5 0 1 0-3.5 8.5L9 15v2H7v2H4v-3l8.5-8.5A5 5 0 0 0 15 4z', 'M16.5 7.5h.01'],
    users: [
        'M15.5 20v-1.5a4 4 0 0 0-4-4h-3a4 4 0 0 0-4 4V20',
        'M10 10.5a3.25 3.25 0 1 0 0-6.5 3.25 3.25 0 0 0 0 6.5z',
        'M20 20v-1.5a4 4 0 0 0-3-3.85',
        'M15.5 4.15a3.25 3.25 0 0 1 0 6.2',
    ],
};

const paths = computed(() => icons[props.name] ?? icons.grid);
</script>

<template>
    <svg
        :width="size"
        :height="size"
        viewBox="0 0 24 24"
        fill="none"
        stroke="currentColor"
        stroke-width="1.7"
        stroke-linecap="round"
        stroke-linejoin="round"
        aria-hidden="true"
        class="shrink-0"
    >
        <path v-for="(d, index) in paths" :key="index" :d="d" />
    </svg>
</template>
