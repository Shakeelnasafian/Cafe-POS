<script setup>
import { computed } from 'vue';
import { amount, date, dateTime, number } from '../lib/format';

/** A table on wide screens, a list of cards on phones. The first column is the card's heading. */
const props = defineProps({
    columns: { type: Array, required: true }, // { key, label, type: text|money|number|decimal|date|datetime }
    rows: Array,
    totals: Object,
    empty: { type: String, default: 'Nothing here yet.' },
    loading: Boolean,
    error: String,
    clickable: Boolean,
});
const emit = defineEmits(['open', 'retry']);
const right = (c) => ['money', 'number', 'decimal'].includes(c.type);
const show = (c, row) => {
    const v = row?.[c.key];
    if (v === null || v === undefined || v === '') return '';
    return { money: amount, number, decimal: number, date, datetime: dateTime }[c.type]?.(v) ?? v;
};
const rest = computed(() => props.columns.slice(1));
</script>
<template>
    <div v-if="error" class="panel p-6 text-center"><p class="mb-3">{{ error }}</p><button class="btn" @click="emit('retry')">Try again</button></div>
    <p v-else-if="!rows" class="panel p-6 text-center text-soft">Loading</p>
    <p v-else-if="!rows.length" class="panel p-6 text-center text-soft">{{ empty }}</p>
    <div v-else :class="{ 'opacity-60': loading }">
        <div class="panel hidden overflow-x-auto md:block">
            <table class="w-full text-left">
                <thead><tr class="border-b border-line text-sm text-soft"><th v-for="c in columns" :key="c.key" class="px-4 py-3 font-semibold whitespace-nowrap" :class="{ 'text-right': right(c) }">{{ c.label }}</th><th v-if="$slots.actions" /></tr></thead>
                <tbody>
                    <tr v-for="(row, i) in rows" :key="row.id ?? i" class="border-b border-line last:border-0" :class="{ 'cursor-pointer hover:bg-paper': clickable, 'font-bold': row.strong }" @click="clickable && emit('open', row)">
                        <td v-for="(c, n) in columns" :key="c.key" class="px-4 py-2.5" :class="{ 'text-right whitespace-nowrap': right(c) }">
                            <button v-if="clickable && n === 0" class="text-left font-semibold" @click.stop="emit('open', row)"><slot :name="c.key" :row="row">{{ show(c, row) }}</slot></button>
                            <slot v-else :name="c.key" :row="row">{{ show(c, row) }}</slot>
                        </td>
                        <td v-if="$slots.actions" class="px-2 text-right whitespace-nowrap" @click.stop><slot name="actions" :row="row" /></td>
                    </tr>
                </tbody>
                <tfoot v-if="totals"><tr class="border-t-2 border-ink font-bold"><td v-for="c in columns" :key="c.key" class="px-4 py-3" :class="{ 'text-right': right(c) }">{{ show(c, totals) }}</td></tr></tfoot>
            </table>
        </div>
        <ul class="panel divide-y divide-line md:hidden">
            <li v-for="(row, i) in rows" :key="row.id ?? i" class="p-4" @click="clickable && emit('open', row)">
                <component :is="clickable ? 'button' : 'div'" class="block text-left font-bold" @click.stop="clickable && emit('open', row)"><slot :name="columns[0].key" :row="row">{{ show(columns[0], row) }}</slot></component>
                <dl class="mt-1 grid gap-y-0.5 text-sm">
                    <template v-for="c in rest" :key="c.key">
                        <div v-if="$slots[c.key] || show(c, row) !== ''" class="flex justify-between gap-4"><dt class="text-soft">{{ c.label }}</dt><dd class="text-right"><slot :name="c.key" :row="row">{{ show(c, row) }}</slot></dd></div>
                    </template>
                </dl>
                <div v-if="$slots.actions" class="mt-2 flex flex-wrap gap-2" @click.stop><slot name="actions" :row="row" /></div>
            </li>
            <li v-if="totals" class="border-t-2 border-ink p-4 font-bold">
                <template v-for="c in columns" :key="c.key"><div v-if="show(c, totals) !== ''" class="flex justify-between"><span>{{ c === columns[0] ? 'Total' : c.label }}</span><span v-if="c !== columns[0]">{{ show(c, totals) }}</span></div></template>
            </li>
        </ul>
    </div>
</template>
