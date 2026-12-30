<script setup>
import { isoDate } from '../lib/format';
import { useCatalog } from '../stores/catalog';

const range = defineModel({ type: Object, required: true });
// After midnight it is still the previous business day until the hour set in Settings.
const today = new Date(Date.now() - (useCatalog().settings.day_starts_at ?? 0) * 36e5);
const back = (days) => isoDate(new Date(today.getFullYear(), today.getMonth(), today.getDate() - days));
const presets = [
    ['Today', back(0), back(0)],
    ['Yesterday', back(1), back(1)],
    ['Last 7 days', back(6), back(0)],
    ['This month', isoDate(new Date(today.getFullYear(), today.getMonth(), 1)), back(0)],
    ['Last month', isoDate(new Date(today.getFullYear(), today.getMonth() - 1, 1)), isoDate(new Date(today.getFullYear(), today.getMonth(), 0))],
];
const pick = (event) => {
    const p = presets[event.target.value];
    if (p) range.value = { from: p[1], to: p[2] };
};
const current = () => presets.findIndex((p) => p[1] === range.value.from && p[2] === range.value.to);
</script>
<template>
    <div class="flex flex-wrap items-center gap-2">
        <select class="input !w-auto" aria-label="Period" :value="current()" @change="pick"><option value="-1">Chosen dates</option><option v-for="(p, i) in presets" :key="p[0]" :value="i">{{ p[0] }}</option></select>
        <input type="date" class="input !w-auto" aria-label="From" :value="range.from" :max="range.to" @change="$event.target.value && (range = { ...range, from: $event.target.value })" />
        <input type="date" class="input !w-auto" aria-label="To" :value="range.to" :min="range.from" @change="$event.target.value && (range = { ...range, to: $event.target.value })" />
    </div>
</template>
