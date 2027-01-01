<script setup>
import { computed, ref } from 'vue';
import DataTable from '../components/DataTable.vue';
import { api } from '../lib/api';
import { amount, date, PAYMENTS, rs } from '../lib/format';
import { useLoad } from '../lib/ui';

const page = useLoad(() => api.get('/dashboard'));
const d = computed(() => page.data);
const max = computed(() => Math.max(1, ...(d.value?.trend ?? []).map((t) => t.sales)));
const day = ref(null);
const shown = computed(() => day.value ?? d.value?.trend.at(-1));
const figures = [
    ['sales', 'Sales'], ['cost', 'Ingredient cost'], ['wastage', 'Wastage'], ['stock_loss', 'Stock losses'], ['expenses', 'Expenses'], ['profit', 'Net profit'],
];
</script>
<template>
    <div class="p-4 lg:p-6">
        <div class="mb-4 flex items-end justify-between"><h1>Dashboard</h1><p v-if="d" class="text-soft">{{ date(d.date) }}</p></div>
        <div v-if="page.error" class="panel p-6 text-center"><p class="mb-3">{{ page.error }}</p><button class="btn" @click="page.reload">Try again</button></div>
        <p v-else-if="!d" class="py-16 text-center text-soft">Loading</p>
        <div v-else class="space-y-4">
            <RouterLink v-if="d.to_review" to="/sales?review=1" class="block rounded-xl bg-mango-soft p-4 font-semibold">{{ d.to_review }} offline {{ d.to_review === 1 ? 'sale has' : 'sales have' }} a different price from the menu. <span class="underline">Check them</span></RouterLink>

            <div v-if="d.today" class="grid gap-4 xl:grid-cols-[1fr_1.3fr]">
                <section class="panel p-5">
                    <h2 class="mb-3">Money</h2>
                    <table class="w-full">
                        <thead class="text-sm text-soft"><tr><th /><th class="pb-1 text-right font-semibold">Today</th><th class="pb-1 text-right font-semibold">This month</th></tr></thead>
                        <tbody><tr v-for="[key, name] in figures" :key="key" class="border-t border-line" :class="{ 'text-lg font-bold': key === 'sales' || key === 'profit' }"><td class="py-2">{{ name }}</td><td v-for="p in ['today', 'month']" :key="p" class="text-right" :class="{ 'text-chilli': key === 'profit' && d[p].profit < 0 }">{{ amount(Math.round(d[p][key])) }}</td></tr></tbody>
                    </table>
                    <p class="mt-2 text-sm text-soft">{{ d.today.orders }} {{ d.today.orders === 1 ? 'order' : 'orders' }} today, {{ d.month.orders }} this month. Amounts in Rs.</p>
                </section>
                <section class="panel flex flex-col p-5">
                    <div class="mb-3 flex flex-wrap items-baseline justify-between gap-x-4"><h2>Sales, last 14 days</h2><p aria-live="polite">{{ date(shown.date) }}: <strong>{{ rs(shown.sales) }}</strong></p></div>
                    <div class="flex min-h-44 flex-1 items-end border-b border-soft" @mouseleave="day = null">
                        <button v-for="t in d.trend" :key="t.date" class="group flex h-full min-h-44 flex-1 items-end justify-center px-px" :aria-label="`${date(t.date)}: ${rs(t.sales)}`" @mouseenter="day = t" @focus="day = t" @click="day = t">
                            <span class="w-full max-w-7 rounded-t" :class="shown === t ? 'bg-mango' : 'bg-leaf'" :style="{ height: `${(t.sales / max) * 100}%`, minHeight: t.sales ? '2px' : 0 }" />
                        </button>
                    </div>
                    <div class="mt-1 flex text-xs text-soft"><span v-for="t in d.trend" :key="t.date" class="flex-1 text-center">{{ Number(t.date.slice(8)) }}</span></div>
                </section>
            </div>

            <div class="grid gap-4 lg:grid-cols-3">
                <section class="panel p-5">
                    <h2 class="mb-1">Low stock</h2>
                    <p v-if="!d.inventory.low.length" class="py-2 text-soft">Everything is above its low level.</p>
                    <ul class="divide-y divide-line"><li v-for="i in d.inventory.low" :key="i.id" class="flex justify-between gap-3 py-2"><span>{{ i.name }}</span><span class="text-right"><strong class="text-chilli">{{ i.stock }}</strong><span class="block text-sm text-soft">low at {{ i.level }}</span></span></li></ul>
                </section>
                <section class="panel p-5">
                    <h2 class="mb-1">Chicken</h2>
                    <ul class="divide-y divide-line"><li v-for="i in d.inventory.chicken" :key="i.id" class="flex justify-between py-2"><span>{{ i.name }}</span><strong :class="{ 'text-chilli': i.is_low }">{{ i.stock }}{{ i.is_low ? ' (low)' : '' }}</strong></li></ul>
                    <p class="mt-3 border-t border-line pt-3">All stock is worth <strong>{{ rs(d.inventory.value) }}</strong> across {{ d.inventory.items }} items.</p>
                </section>
                <section v-if="d.top" class="panel p-5">
                    <h2 class="mb-1">Best sellers this month</h2>
                    <p v-if="!d.top.length" class="py-2 text-soft">No sales yet this month.</p>
                    <ul class="divide-y divide-line"><li v-for="t in d.top" :key="t.name" class="flex justify-between gap-3 py-2"><span>{{ t.name }} <span class="text-soft">x{{ t.quantity }}</span></span><strong>{{ amount(t.sales) }}</strong></li></ul>
                </section>
            </div>

            <section v-if="d.recent">
                <h2 class="mb-2">Recent sales</h2>
                <DataTable :rows="d.recent" :columns="[{ key: 'invoice_no', label: 'Bill' }, { key: 'sold_at', label: 'Time', type: 'datetime' }, { key: 'cashier', label: 'Cashier' }, { key: 'payment_method', label: 'Paid by' }, { key: 'total', label: 'Total', type: 'money' }]" empty="No sales yet.">
                    <template #payment_method="{ row }">{{ row.status === 'cancelled' ? 'Cancelled' : PAYMENTS[row.payment_method] }}</template>
                </DataTable>
            </section>
        </div>
    </div>
</template>
