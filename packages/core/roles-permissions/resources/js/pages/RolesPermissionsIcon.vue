<script setup lang="ts">
type IconName = 'shield' | 'plus' | 'key' | 'users' | 'layers' | 'book' | 'refresh' | 'check' | 'more' | 'eye' | 'edit' | 'trash' | 'restore' | 'grid' | 'download' | 'upload';

const props = defineProps<{ name: IconName }>();
const paths: Record<IconName, string[]> = {
    shield: ['M12 22s8-4 8-11V5l-8-3-8 3v6c0 7 8 11 8 11z', 'm9 12 2 2 4-4'],
    plus: ['M12 5v14', 'M5 12h14'],
    key: ['M15 7a3 3 0 1 0-5.8 1.1L2 15.3V22h6v-3h3v-3h3l2-2a3 3 0 0 0-1-7z'],
    users: ['M16 21v-2a4 4 0 0 0-4-4H8a4 4 0 0 0-4 4v2', 'M10 11a4 4 0 1 0 0-8 4 4 0 0 0 0 8', 'M20 21v-2a4 4 0 0 0-3-3.87', 'M16 3.13a4 4 0 0 1 0 7.75'],
    layers: ['m12 2 9 5-9 5-9-5 9-5z', 'm3 12 9 5 9-5', 'm3 17 9 5 9-5'],
    book: ['M4 5.5A2.5 2.5 0 0 1 6.5 3H20v16H6.5A2.5 2.5 0 0 0 4 21z', 'M4 5.5v15.5', 'M8 7h8', 'M8 11h7'],
    refresh: ['M20 11a8 8 0 0 0-14.9-4L4 9', 'M4 4v5h5', 'M4 13a8 8 0 0 0 14.9 4L20 15', 'M20 20v-5h-5'],
    check: ['m5 12 4 4L19 6'],
    more: ['M5 12h.01', 'M12 12h.01', 'M19 12h.01'],
    eye: ['M2 12s3.6-7 10-7 10 7 10 7-3.6 7-10 7-10-7-10-7z', 'M12 9a3 3 0 1 0 0 6 3 3 0 0 0 0-6z'],
    edit: ['M12 20h9', 'M16.5 3.5a2.1 2.1 0 0 1 3 3L8 18l-4 1 1-4z'],
    trash: ['M3 6h18', 'M8 6V4h8v2', 'M19 6l-1 14H6L5 6', 'M10 11v5', 'M14 11v5'],
    restore: ['M3 12a9 9 0 1 0 2.6-6.4L3 8', 'M3 3v5h5', 'M12 7v5l3 2'],
    grid: ['M3 3h7v7H3z', 'M14 3h7v7h-7z', 'M14 14h7v7h-7z', 'M3 14h7v7H3z'],
    download: ['M12 3v12', 'm7 10 5 5 5-5', 'M5 21h14'],
    upload: ['M12 15V3', 'm7 8 5-5 5 5', 'M5 21h14'],
};
</script>

<template>
    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
        <path v-for="(path, index) in paths[props.name]" :key="index" :d="path" />
    </svg>
</template>
