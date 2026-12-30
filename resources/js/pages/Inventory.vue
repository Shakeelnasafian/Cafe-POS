<script setup>
import { computed, ref } from 'vue';
import Confirm from '../components/Confirm.vue';
import DataTable from '../components/DataTable.vue';
import Field from '../components/Field.vue';
import Modal from '../components/Modal.vue';
import PageHead from '../components/PageHead.vue';
import { api } from '../lib/api';
import { newUuid } from '../lib/cart';
import { rs, STOCK_CATEGORIES, UNITS } from '../lib/format';
import { useAction, useLoad } from '../lib/ui';
import { MOVEMENTS } from '../lib/stock';

const props = defineProps({ chicken: Boolean });
const list = useLoad(() => api.get('/inventory', { category: props.chicken ? 'chicken' : '' }));
const search = ref('');
const category = ref('');
const lowOnly = ref(false);
const rows = computed(() => list.data?.data.filter((i) => i.name.toLowerCase().includes(search.value.toLowerCase()) && (!category.value || i.category === category.value) && (!lowOnly.value || i.is_low)));
const { busy, run } = useAction();
const UNIT = { kg: 'KG', g: 'gram', litre: 'litre', ml: 'ML', piece: 'piece', bottle: 'bottle' };
const guessed = computed(() => list.data?.data.filter((i) => i.cost_is_estimate).length);

const form = ref(null);
const add = () => (form.value = { name: '', category: props.chicken ? 'chicken' : 'ingredient', unit: 'kg', low_stock_level: null, opening_stock: null, opening_cost: null });
const save = () => run(async () => {
    const f = form.value;
    await (f.id ? api.put(`/inventory/${f.id}`, f) : api.post('/inventory', f));
    form.value = null;
    item.value = null;
    list.reload();
}, 'Stock item saved');

const item = ref(null);
const detail = ref(null);
const open = (row) => run(async () => {
    const [info, moves] = await Promise.all([api.get(`/inventory/${row.id}`), api.get('/stock-movements', { item_id: row.id })]);
    item.value = info.data;
    detail.value = { purchases: info.purchases, moves: moves.data };
});
const adjust = ref(null);
const TYPES = { count: 'Count: set the stock to what is really there', wastage: 'Wastage: spoiled, burnt or dropped', stock_in: 'Stock in: added without a purchase', stock_out: 'Stock out: taken for something other than a sale' };
const saveAdjust = () => run(async () => {
    const { data } = await api.post(`/inventory/${adjust.value.id}/adjust`, adjust.value, { once: adjust.value.key });
    adjust.value = null;
    list.reload();
    if (item.value) open(data);
}, 'Stock updated');
const startAdjust = (i, type = 'count') => (adjust.value = { key: newUuid(), id: i.id, name: i.name, stock_label: i.stock_label, units: i.units, type, quantity: null, unit: i.unit, note: '', unit_cost: null });
const removing = ref(null);
const remove = () => run(async () => {
    await api.delete(`/inventory/${removing.value.id}`);
    removing.value = item.value = null;
    list.reload();
}, 'Stock item deleted');
</script>
<template>
    <div class="p-4 lg:p-6">
        <PageHead :title="chicken ? 'Chicken stock' : 'Inventory'"><button class="btn btn-main" @click="add">{{ chicken ? 'Add chicken type' : 'Add stock item' }}</button></PageHead>

        <p v-if="guessed" class="mb-4 rounded-lg bg-mango-soft p-3">{{ guessed }} {{ guessed === 1 ? 'price is' : 'prices are' }} an estimate from the market. Open an item and press Edit to correct its price, or record a purchase and it updates by itself.</p>
        <template v-if="chicken">
            <p v-if="list.error" class="panel p-6 text-center">{{ list.error }}</p>
            <div class="grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
                <section v-for="i in list.data?.data" :key="i.id" class="panel p-5" :class="{ '!border-chilli': i.is_low }">
                    <div class="flex items-start justify-between gap-2"><h2>{{ i.name }}</h2><span v-if="i.is_low" class="tag bg-chilli-soft text-chilli">Low</span></div>
                    <p class="my-2 text-3xl font-bold tracking-tight">{{ i.stock_label }}</p>
                    <dl class="space-y-1 text-sm"><div class="flex justify-between"><dt class="text-soft">Average price per KG</dt><dd><span v-if="i.cost_is_estimate" class="tag mr-1 bg-mango-soft">Estimate</span>{{ rs(i.average_cost) }}</dd></div><div class="flex justify-between"><dt class="text-soft">Worth</dt><dd>{{ rs(i.value) }}</dd></div><div class="flex justify-between"><dt class="text-soft">Low at</dt><dd>{{ i.low_label }}</dd></div></dl>
                    <div class="mt-4 grid grid-cols-2 gap-2"><button class="btn btn-small" @click="startAdjust(i)">Update</button><button class="btn btn-small" @click="open(i)">History</button></div>
                </section>
            </div>
        </template>
        <template v-else>
            <div class="mb-4 flex flex-wrap items-center gap-2">
                <input v-model="search" type="search" class="input sm:!w-64" placeholder="Search items" aria-label="Search items" />
                <select v-model="category" class="input !w-auto" aria-label="Category"><option value="">All categories</option><option v-for="(n, k) in STOCK_CATEGORIES" :key="k" :value="k">{{ n }}</option></select>
                <Field v-model="lowOnly" type="checkbox" label="Low stock only" />
            </div>
            <DataTable :rows="rows" :loading="list.loading" :error="list.error" clickable :empty="list.data?.data.length ? 'No items match.' : 'Add your ingredients, drinks and packaging to start tracking stock.'" :columns="[{ key: 'name', label: 'Item' }, { key: 'category', label: 'Category' }, { key: 'stock', label: 'In stock', type: 'number' }, { key: 'low_label', label: 'Low at', type: 'number' }, { key: 'average_cost', label: 'Average price', type: 'money' }, { key: 'value', label: 'Worth', type: 'money' }]" @open="open" @retry="list.reload">
                <template #category="{ row }">{{ STOCK_CATEGORIES[row.category] }}</template>
                <template #stock="{ row }"><strong :class="{ 'text-chilli': row.is_low }">{{ row.stock_label }}{{ row.is_low ? ' (low)' : '' }}</strong></template>
                <template #low_label="{ row }">{{ row.low_label }}</template>
                <template #average_cost="{ row }"><span v-if="row.cost_is_estimate" class="tag mr-1 bg-mango-soft">Estimate</span>{{ rs(row.average_cost) }}</template>
                <template #actions="{ row }"><button class="btn btn-small" @click="startAdjust(row)">Update stock</button></template>
            </DataTable>
        </template>

        <Modal v-if="form" :title="form.id ? `Edit ${form.name}` : 'Add stock item'" @close="form = null">
            <form id="item" class="grid gap-4 sm:grid-cols-2" @submit.prevent="save">
                <Field v-model="form.name" class="sm:col-span-2" label="Name" maxlength="150" required />
                <Field v-model="form.category" label="Category" :options="STOCK_CATEGORIES" />
                <Field v-model="form.unit" label="Kept in" :options="form.units ? Object.fromEntries(form.units.map((u) => [u, UNITS[u]])) : UNITS" />
                <Field v-model="form.low_stock_level" label="Warn when stock falls to" type="number" min="0" :hint="`In ${UNITS[form.unit]}`" />
                <template v-if="!form.id"><Field v-model="form.opening_stock" label="Stock you have now" type="number" min="0" :hint="`In ${UNITS[form.unit]}`" /><Field v-model="form.opening_cost" label="Price paid per unit (Rs)" type="number" min="0" hint="Used to work out recipe cost" /></template>
                <Field v-else-if="form.unit === item.unit" v-model="form.average_cost" :label="`Price per ${UNIT[form.unit]} (Rs)`" type="number" min="0" :hint="form.cost_is_estimate ? 'This is an estimate. Your first purchase replaces it.' : 'Purchases keep this up to date by themselves'" />
            </form>
            <template #footer><button form="item" class="btn btn-main" :disabled="busy">Save item</button></template>
        </Modal>

        <Modal v-if="item && !form && !adjust && !removing" wide :title="item.name" @close="item = null">
            <div class="mb-5 flex flex-wrap items-end justify-between gap-3"><div><p class="text-3xl font-bold">{{ item.stock_label }}</p><p class="text-soft">Average price {{ rs(item.average_cost) }} per {{ UNITS[item.unit] }}, worth {{ rs(item.value) }}</p></div><div class="flex flex-wrap gap-2"><button class="btn btn-small" @click="startAdjust(item)">Update stock</button><button class="btn btn-small" @click="form = { ...item }">Edit</button><button class="btn btn-small text-chilli" @click="removing = item">Delete</button></div></div>
            <h3 class="mb-2 font-bold">Purchases</h3>
            <DataTable class="mb-5" :rows="detail.purchases" empty="Not bought through a purchase yet." :columns="[{ key: 'date', label: 'Date', type: 'date' }, { key: 'supplier', label: 'Supplier' }, { key: 'quantity', label: 'Quantity', type: 'decimal' }, { key: 'unit_price', label: 'Price each', type: 'money' }, { key: 'total', label: 'Total', type: 'money' }]" />
            <h3 class="mb-2 font-bold">Latest stock changes</h3>
            <DataTable :rows="detail.moves" empty="No changes yet." :columns="[{ key: 'type', label: 'Change' }, { key: 'occurred_at', label: 'Time', type: 'datetime' }, { key: 'note', label: 'Details' }, { key: 'change', label: 'Quantity', type: 'number' }, { key: 'balance', label: 'Stock after', type: 'number' }]"><template #type="{ row }">{{ MOVEMENTS[row.type] }}</template><template #change="{ row }">{{ row.change }}</template><template #balance="{ row }">{{ row.balance }}</template></DataTable>
        </Modal>

        <Modal v-if="adjust" :title="`Update ${adjust.name}`" @close="adjust = null">
            <form id="adjust" class="space-y-4" @submit.prevent="saveAdjust">
                <p>On record: <strong>{{ adjust.stock_label }}</strong></p>
                <Field v-model="adjust.type" label="What happened?" :options="TYPES" />
                <div class="grid grid-cols-2 gap-3"><Field v-model="adjust.quantity" :label="adjust.type === 'count' ? 'Counted quantity' : 'Quantity'" type="number" min="0" required /><Field v-model="adjust.unit" label="Unit" :options="Object.fromEntries(adjust.units.map((u) => [u, UNITS[u]]))" /></div>
                <Field v-if="adjust.type === 'stock_in'" v-model="adjust.unit_cost" label="Price per unit (Rs, optional)" type="number" min="0" hint="Leave empty to keep the average price" />
                <Field v-model="adjust.note" :label="adjust.type === 'count' ? 'Note (optional)' : 'Reason'" maxlength="255" :required="adjust.type !== 'count'" />
            </form>
            <template #footer><button form="adjust" class="btn btn-main" :disabled="busy">Save change</button></template>
        </Modal>
        <Confirm v-if="removing" :title="`Delete ${removing.name}?`" action="Delete item" :busy="busy" @close="removing = null" @yes="remove">It disappears from stock lists. Its history stays in the reports.</Confirm>
    </div>
</template>
