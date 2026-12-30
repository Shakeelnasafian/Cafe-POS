<script setup>
import { computed, ref, watch } from 'vue';
import DataTable from '../components/DataTable.vue';
import Field from '../components/Field.vue';
import Icon from '../components/Icon.vue';
import Modal from '../components/Modal.vue';
import PageHead from '../components/PageHead.vue';
import Pager from '../components/Pager.vue';
import { api } from '../lib/api';
import { newUuid } from '../lib/cart';
import { date, isoDate, PAYMENTS, rs, UNITS, words } from '../lib/format';
import { useAction, useLoad } from '../lib/ui';

const status = ref('');
const page = ref(1);
const list = useLoad(() => api.get('/purchases', { status: status.value, page: page.value }));
watch(status, () => (page.value === 1 ? list.reload() : (page.value = 1)));
watch(page, list.reload);
const { busy, run } = useAction();

const form = ref(null);
const lookups = ref(null);
const line = () => ({ inventory_item_id: null, quantity: null, unit: null, unit_price: null });
const add = () => run(async () => {
    const [suppliers, stock] = await Promise.all([api.get('/suppliers'), api.get('/inventory')]);
    lookups.value = { suppliers: suppliers.data, stock: stock.data, byId: Object.fromEntries(stock.data.map((s) => [s.id, s])) };
    form.value = { key: newUuid(), supplier_id: suppliers.data[0]?.id, purchase_date: isoDate(), supplier_invoice: '', receive: true, paid_amount: null, payment_method: 'cash', note: '', items: [line()] };
});
const picked = (l) => (l.unit = lookups.value.byId[l.inventory_item_id].unit);
const total = computed(() => form.value?.items.reduce((n, l) => n + (l.quantity || 0) * (l.unit_price || 0), 0));
const save = () => run(async () => {
    await api.post('/purchases', { ...form.value, paid_amount: form.value.paid_amount || 0 }, { once: form.value.key });
    form.value = null;
    list.reload();
}, 'Purchase saved');

const open = ref(null);
const show = (row) => run(async () => (open.value = (await api.get(`/purchases/${row.id}`)).data));
const act = (action, done) => run(async () => {
    open.value = (await api.post(`/purchases/${open.value.id}/${action}`)).data;
    list.reload();
}, done);
const colour = { ordered: 'bg-mango-soft', received: 'bg-good-soft text-good', cancelled: 'bg-line' };
</script>
<template>
    <div class="p-4 lg:p-6">
        <PageHead title="Purchases"><button class="btn btn-main" :disabled="busy" @click="add">Add purchase</button></PageHead>
        <div class="mb-4 flex flex-wrap gap-2"><button v-for="[k, n] in [['', 'All'], ['ordered', 'Waiting for delivery'], ['received', 'Received']]" :key="k" class="choice" :aria-pressed="status === k" @click="status = k">{{ n }}</button></div>
        <DataTable :rows="list.data?.data" :loading="list.loading" :error="list.error" clickable empty="No purchases yet." :columns="[{ key: 'id', label: 'Purchase' }, { key: 'purchase_date', label: 'Date', type: 'date' }, { key: 'supplier', label: 'Supplier' }, { key: 'items_count', label: 'Items', type: 'number' }, { key: 'status', label: 'Status' }, { key: 'total', label: 'Total', type: 'money' }]" @open="show" @retry="list.reload">
            <template #id="{ row }">#{{ row.id }}</template><template #supplier="{ row }">{{ row.supplier.name }}</template>
            <template #status="{ row }"><span class="tag" :class="colour[row.status]">{{ words(row.status) }}</span></template>
        </DataTable>
        <Pager v-model="page" :data="list.data" />

        <Modal v-if="form" wide title="Add purchase" @close="form = null">
            <p v-if="!lookups.suppliers.length || !lookups.stock.length">Add at least one supplier and one stock item first.</p>
            <form v-else id="purchase" class="space-y-5" @submit.prevent="save">
                <div class="grid gap-4 sm:grid-cols-3"><Field v-model="form.supplier_id" label="Supplier" :options="lookups.suppliers" required /><Field v-model="form.purchase_date" label="Date" type="date" :max="isoDate()" required /><Field v-model="form.supplier_invoice" label="Supplier bill no. (optional)" maxlength="100" /></div>
                <fieldset>
                    <legend class="label">Items bought</legend>
                    <div v-for="(l, i) in form.items" :key="i" class="mb-3 grid grid-cols-[1fr_1fr_auto] gap-2 border-b border-line pb-3 sm:grid-cols-[2fr_1fr_1fr_1fr_auto] sm:border-0 sm:pb-0">
                        <select v-model="l.inventory_item_id" class="input col-span-2 sm:col-span-1" aria-label="Item" required @change="picked(l)"><option v-for="s in lookups.stock" :key="s.id" :value="s.id">{{ s.name }}</option></select>
                        <button type="button" class="btn btn-quiet w-11 !px-0 sm:order-last" :disabled="form.items.length === 1" aria-label="Remove item" @click="form.items.splice(i, 1)"><Icon name="close" /></button>
                        <input v-model.number="l.quantity" type="number" min="0" step="any" class="input" placeholder="Quantity" aria-label="Quantity" required />
                        <select v-model="l.unit" class="input" aria-label="Unit" required><option v-for="u in lookups.byId[l.inventory_item_id]?.units" :key="u" :value="u">{{ UNITS[u] }}</option></select>
                        <input v-model.number="l.unit_price" type="number" min="0" step="any" class="input" :placeholder="l.unit ? `Rs per ${{ kg: 'KG', g: 'gram', litre: 'litre', ml: 'ml', piece: 'piece', bottle: 'bottle' }[l.unit]}` : 'Price each'" aria-label="Price per unit" required />
                    </div>
                    <button type="button" class="btn btn-small" @click="form.items.push(line())"><Icon name="plus" />Add item</button>
                </fieldset>
                <p class="text-xl font-bold">Total {{ rs(total) }}</p>
                <div class="grid gap-4 sm:grid-cols-2"><Field v-model="form.paid_amount" label="Paid now (Rs)" type="number" min="0" placeholder="0" hint="The rest is added to what you owe the supplier" /><Field v-model="form.payment_method" label="Paid by" :options="PAYMENTS" /></div>
                <Field v-model="form.receive" type="checkbox" label="Goods have arrived: add them to stock now" />
            </form>
            <template #footer><button form="purchase" class="btn btn-main" :disabled="busy || !lookups.suppliers.length">Save purchase</button></template>
        </Modal>

        <Modal v-if="open" wide :title="`Purchase #${open.id}`" @close="open = null">
            <p class="mb-3">{{ open.supplier.name }}, {{ date(open.purchase_date) }}<span v-if="open.supplier_invoice">, bill {{ open.supplier_invoice }}</span> <span class="tag" :class="colour[open.status]">{{ words(open.status) }}</span></p>
            <DataTable :rows="open.items" :totals="{ name: 'Total', line_total: open.total }" :columns="[{ key: 'name', label: 'Item' }, { key: 'quantity', label: 'Quantity' }, { key: 'unit_price', label: 'Price each', type: 'money' }, { key: 'line_total', label: 'Total', type: 'money' }]" />
            <template v-if="open.status === 'ordered'" #footer><button class="btn text-chilli" :disabled="busy" @click="act('cancel', 'Purchase cancelled')">Cancel purchase</button><button class="btn btn-main" :disabled="busy" @click="act('receive', 'Stock added')">Goods arrived, add to stock</button></template>
        </Modal>
    </div>
</template>
