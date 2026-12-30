<script setup>
import { ref } from 'vue';
import Confirm from '../components/Confirm.vue';
import DataTable from '../components/DataTable.vue';
import Field from '../components/Field.vue';
import Modal from '../components/Modal.vue';
import PageHead from '../components/PageHead.vue';
import { api } from '../lib/api';
import { newUuid } from '../lib/cart';
import { isoDate, PAYMENTS, rs, words } from '../lib/format';
import { useAction, useLoad } from '../lib/ui';

const list = useLoad(() => api.get('/suppliers'));
const { busy, run } = useAction();
const form = ref(null);
const save = () => run(async () => {
    const f = form.value;
    await (f.id ? api.put(`/suppliers/${f.id}`, f) : api.post('/suppliers', f));
    form.value = open.value = null;
    list.reload();
}, 'Supplier saved');
const open = ref(null);
const show = (row) => run(async () => (open.value = await api.get(`/suppliers/${row.id}`)));
const payment = ref(null);
const pay = () => run(async () => {
    await api.post(`/suppliers/${payment.value.supplier.id}/payments`, payment.value, { once: payment.value.key });
    const supplier = payment.value.supplier;
    payment.value = null;
    list.reload();
    if (open.value) show(supplier);
}, 'Payment recorded');
const startPay = (s) => (payment.value = { key: newUuid(), supplier: s, amount: s.balance > 0 ? s.balance : null, method: 'cash', paid_on: isoDate(), note: '' });
const removing = ref(null);
const remove = () => run(async () => {
    await api.delete(`/suppliers/${removing.value.id}`);
    removing.value = open.value = null;
    list.reload();
}, 'Supplier deleted');
</script>
<template>
    <div class="p-4 lg:p-6">
        <PageHead title="Suppliers"><button class="btn btn-main" @click="form = { name: '', phone: '', address: '', opening_balance: null }">Add supplier</button></PageHead>
        <DataTable :rows="list.data?.data" :loading="list.loading" :error="list.error" clickable empty="Add the people you buy chicken, vegetables and drinks from." :columns="[{ key: 'name', label: 'Supplier' }, { key: 'phone', label: 'Phone' }, { key: 'purchased', label: 'Bought', type: 'money' }, { key: 'paid', label: 'Paid', type: 'money' }, { key: 'balance', label: 'You owe', type: 'money' }]" @open="show" @retry="list.reload"><template #actions="{ row }"><button class="btn btn-small" @click="startPay(row)">Pay</button></template></DataTable>

        <Modal v-if="form" :title="form.id ? `Edit ${form.name}` : 'Add supplier'" @close="form = null"><form id="supplier" class="space-y-4" @submit.prevent="save"><Field v-model="form.name" label="Name" maxlength="150" required /><Field v-model="form.phone" label="Phone" type="tel" maxlength="30" /><Field v-model="form.address" label="Address" maxlength="255" /><Field v-model="form.opening_balance" label="Already owed before using this system (Rs)" type="number" placeholder="0" /></form><template #footer><button form="supplier" class="btn btn-main" :disabled="busy">Save supplier</button></template></Modal>
        <Modal v-if="open && !form && !payment && !removing" wide :title="open.data.name" @close="open = null">
            <div class="mb-5 flex flex-wrap items-end justify-between gap-3"><div><p class="text-soft">You owe</p><p class="text-3xl font-bold">{{ rs(open.data.balance) }}</p></div><div class="flex flex-wrap gap-2"><button class="btn btn-main btn-small" @click="startPay(open.data)">Record payment</button><button class="btn btn-small" @click="form = { ...open.data }">Edit</button><button class="btn btn-small text-chilli" @click="removing = open.data">Delete</button></div></div>
            <h3 class="mb-2 font-bold">Purchases</h3>
            <DataTable class="mb-5" :rows="open.purchases" empty="No purchases yet." :columns="[{ key: 'id', label: 'Purchase' }, { key: 'purchase_date', label: 'Date', type: 'date' }, { key: 'supplier_invoice', label: 'Their bill' }, { key: 'status', label: 'Status' }, { key: 'total', label: 'Total', type: 'money' }]"><template #id="{ row }">#{{ row.id }}</template><template #status="{ row }">{{ words(row.status) }}</template></DataTable>
            <h3 class="mb-2 font-bold">Payments</h3>
            <DataTable :rows="open.payments" empty="No payments yet." :columns="[{ key: 'paid_on', label: 'Date', type: 'date' }, { key: 'method', label: 'Paid by' }, { key: 'note', label: 'Note' }, { key: 'amount', label: 'Amount', type: 'money' }]"><template #method="{ row }">{{ PAYMENTS[row.method] }}</template></DataTable>
        </Modal>
        <Modal v-if="payment" :title="`Pay ${payment.supplier.name}`" @close="payment = null"><form id="pay" class="space-y-4" @submit.prevent="pay"><p>You owe {{ rs(payment.supplier.balance) }}.</p><Field v-model="payment.amount" label="Amount (Rs)" type="number" min="0.01" required /><div class="grid grid-cols-2 gap-3"><Field v-model="payment.method" label="Paid by" :options="PAYMENTS" /><Field v-model="payment.paid_on" label="Date" type="date" :max="isoDate()" required /></div><Field v-model="payment.note" label="Note (optional)" maxlength="255" /></form><template #footer><button form="pay" class="btn btn-main" :disabled="busy">Record payment</button></template></Modal>
        <Confirm v-if="removing" :title="`Delete ${removing.name}?`" action="Delete supplier" :busy="busy" @close="removing = null" @yes="remove">Past purchases stay in the reports.</Confirm>
    </div>
</template>
