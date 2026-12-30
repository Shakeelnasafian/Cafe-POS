<script setup>
import { reactive, ref, watch } from 'vue';
import DataTable from '../components/DataTable.vue';
import DateRange from '../components/DateRange.vue';
import PageHead from '../components/PageHead.vue';
import Pager from '../components/Pager.vue';
import { api } from '../lib/api';
import { isoDate, STOCK_CATEGORIES } from '../lib/format';
import { MOVEMENTS } from '../lib/stock';
import { useLoad } from '../lib/ui';

const range = ref({ from: isoDate(new Date(Date.now() - 6 * 864e5)), to: isoDate() });
const filter = reactive({ type: '', category: '' });
const page = ref(1);
const list = useLoad(() => api.get('/stock-movements', { ...range.value, ...filter, page: page.value }));
watch([range, filter], () => (page.value === 1 ? list.reload() : (page.value = 1)));
watch(page, list.reload);
const columns = [{ key: 'item', label: 'Item' }, { key: 'type', label: 'Change' }, { key: 'occurred_at', label: 'Time', type: 'datetime' }, { key: 'note', label: 'Details' }, { key: 'user', label: 'By' }, { key: 'change', label: 'Quantity', type: 'number' }, { key: 'balance', label: 'Stock after', type: 'number' }];
</script>
<template>
    <div class="p-4 lg:p-6">
        <PageHead title="Stock history" />
        <div class="mb-4 flex flex-wrap gap-2">
            <DateRange v-model="range" />
            <select v-model="filter.type" class="input !w-auto" aria-label="Type of change"><option value="">All changes</option><option v-for="(n, k) in MOVEMENTS" :key="k" :value="k">{{ n }}</option></select>
            <select v-model="filter.category" class="input !w-auto" aria-label="Category"><option value="">All categories</option><option v-for="(n, k) in STOCK_CATEGORIES" :key="k" :value="k">{{ n }}</option></select>
        </div>
        <DataTable :columns="columns" :rows="list.data?.data" :loading="list.loading" :error="list.error" empty="No stock changes match." @retry="list.reload"><template #type="{ row }">{{ MOVEMENTS[row.type] }}</template><template #change="{ row }">{{ row.change }}</template><template #balance="{ row }">{{ row.balance }}</template></DataTable>
        <Pager v-model="page" :data="list.data" />
    </div>
</template>
