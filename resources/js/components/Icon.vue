<script setup>
defineProps({ name: String });
const paths = {
    sell: 'M4 5h2l2 10h9l2-7H7M9 19.5h.01M16 19.5h.01',
    home: 'M4 11l8-7 8 7v9H4zM10 20v-6h4v6',
    bill: 'M6 3h12v18l-3-2-3 2-3-2-3 2zM9 8h6M9 12h6',
    box: 'M4 8l8-4 8 4v8l-8 4-8-4zM4 8l8 4 8-4M12 12v8',
    drum: 'M14 4a5 5 0 0 1 6 6c-1 4-5 5-8 5l-5 5-1-2-2-1 5-5c0-3 1-7 5-8z',
    clock: 'M12 3a9 9 0 1 0 0 18 9 9 0 0 0 0-18zM12 7v5l3 2',
    truck: 'M3 6h11v10H3zM14 10h4l3 3v3h-7M7 19h.01M17 19h.01',
    person: 'M12 11.500a4 4 0 1 0 0-8 4 4 0 0 0 0 8zM4.500 20.500c0-4 3-6.500 7.500-6.500s7.500 2.500 7.500 6.500',
    people: 'M9 11a3.5 3.5 0 1 0 0-7 3.5 3.5 0 0 0 0 7zM3 20c0-3.5 2.5-6 6-6s6 2.5 6 6M16 4.5a3.5 3.5 0 0 1 0 6.500M18 14.500c2 .8 3 3 3 5.500',
    tag: 'M4 4h8l8 8-8 8-8-8zM8.500 8.500h.01',
    list: 'M9 6h11M9 12h11M9 18h11M4 6h.01M4 12h.01M4 18h.01',
    star: 'M12 4l2.400 5 5.600.700-4 3.900 1 5.400-5-2.700-5 2.700 1-5.400-4-3.900 5.600-.700z',
    cash: 'M3 7h18v10H3zM12 9.500a2.500 2.500 0 1 0 0 5 2.500 2.500 0 0 0 0-5zM6 12h.01M18 12h.01',
    chart: 'M4 20h16M7 16v-5M12 16V6M17 16v-8',
    gear: 'M4 7h9M17 7h3M4 17h3M11 17h9M15 4.500v5M9 14.500v5',
    save: 'M12 4v10M8 10l4 4 4-4M4 16v4h16v-4',
    more: 'M4 7h16M4 12h16M4 17h16',
    plus: 'M12 5v14M5 12h14',
    minus: 'M5 12h14',
    close: 'M6 6l12 12M18 6L6 18',
    search: 'M11 5a6 6 0 1 0 0 12 6 6 0 0 0 0-12zM15.500 15.500L20 20',
    out: 'M14 4h6v16h-6M4 12h11M11 8l4 4-4 4',
    phone: 'M6 4h3l2 5-2.500 1.500a11 11 0 0 0 5 5L15 13l5 2v3a2 2 0 0 1-2 2A15 15 0 0 1 4 6a2 2 0 0 1 2-2z',
    chat: 'M4 20l1.300-4A8 8 0 1 1 8.500 19zM8.500 10.500h7M8.500 13.500h4.500',
    back: 'M19 12H5M11 6l-6 6 6 6',
    pin: 'M12 21c4-4.500 6.500-7.700 6.500-11a6.500 6.500 0 0 0-13 0c0 3.300 2.500 6.500 6.500 11zM12 12.500a2.500 2.500 0 1 0 0-5 2.500 2.500 0 0 0 0 5z',
    bin: 'M5 7h14M10 7V4h4v3M7 7l1 13h8l1-13M10.500 11v5M13.500 11v5',
    check: 'M5 12.500l4.500 4.500L19 7.500',
    print: 'M7 9V4h10v5M7 17H4V9h16v8h-3M7 14h10v6H7z',
};
</script>
<template>
    <svg viewBox="0 0 24 24" width="22" height="22" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round" class="shrink-0" aria-hidden="true"><path :d="paths[name]" /></svg>
</template>
