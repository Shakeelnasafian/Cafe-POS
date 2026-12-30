<script setup>
import { computed, ref, watch } from 'vue';
import DataTable from '../components/DataTable.vue';
import DateRange from '../components/DateRange.vue';
import PageHead from '../components/PageHead.vue';
import { api } from '../lib/api';
import { isoDate } from '../lib/format';
import { useAction, useLoad } from '../lib/ui';
import { useAuth } from '../stores/auth';

const auth = useAuth();
const all = [
    ['sales-daily', 'Daily sales', 1], ['sales-monthly', 'Monthly sales', 1], ['profit-loss', 'Profit and loss', 1], ['products', 'Product sales', 1], ['deals', 'Deal sales', 1],
    ['payments', 'Payment methods', 1], ['cashiers', 'Cashiers', 1], ['expenses', 'Expenses', 1], ['inventory', 'Inventory'], ['chicken', 'Chicken stock'], ['purchases', 'Purchases'], ['wastage', 'Wastage'],
];
const reports = computed(() => all.filter(([, , money]) => !money || auth.can('reports.finance')));
const report = ref(reports.value[0][0]);
const now = new Date();
const range = ref({ from: isoDate(new Date(now.getFullYear(), now.getMonth(), 1)), to: isoDate() });
const page = useLoad(() => api.get(`/reports/${report.value}`, range.value));
watch([report, range], ([r], [before]) => {
    if (r !== before) page.data = null;
    page.reload();
});
const { busy, run } = useAction();
const save = (format) => run(() => api.download(`/reports/${report.value}/export`, { ...range.value, format }, `${report.value}-${range.value.from}-to-${range.value.to}.${format}`));
</script>
<template>
    <div class="p-4 lg:p-6">
        <PageHead title="Reports"><button class="btn" :disabled="busy || !page.data" @click="save('pdf')">Download PDF</button><button class="btn" :disabled="busy || !page.data" @click="save('xlsx')">Download Excel</button></PageHead>
        <div class="mb-4 flex flex-wrap gap-2"><select v-model="report" class="input !w-auto font-semibold" aria-label="Report"><option v-for="[k, n] in reports" :key="k" :value="k">{{ n }}</option></select><DateRange v-model="range" /></div>
        <DataTable :columns="page.data?.columns ?? []" :rows="page.data?.rows" :totals="page.data?.totals" :loading="page.loading" :error="page.error" empty="Nothing recorded in this period." @retry="page.reload" />
        <p v-if="page.data?.note" class="mt-3 max-w-prose text-sm text-soft">{{ page.data.note }}</p>
    </div>
</template>
