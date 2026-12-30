<script setup>
import { ref, watch } from 'vue';
import Confirm from '../components/Confirm.vue';
import DataTable from '../components/DataTable.vue';
import DateRange from '../components/DateRange.vue';
import Field from '../components/Field.vue';
import Modal from '../components/Modal.vue';
import PageHead from '../components/PageHead.vue';
import Pager from '../components/Pager.vue';
import { api } from '../lib/api';
import { newUuid } from '../lib/cart';
import { isoDate, PAYMENTS, rs } from '../lib/format';
import { useAction, useLoad } from '../lib/ui';

const now = new Date();
const range = ref({ from: isoDate(new Date(now.getFullYear(), now.getMonth(), 1)), to: isoDate() });
const category = ref('');
const page = ref(1);
const categories = useLoad(async () => (await api.get('/expense-categories')).data);
const list = useLoad(() => api.get('/expenses', { ...range.value, category_id: category.value, page: page.value }));
watch([range, category], () => (page.value === 1 ? list.reload() : (page.value = 1)));
watch(page, list.reload);
const { busy, run } = useAction();
const form = ref(null);
const add = () => (form.value = { key: newUuid(), expense_category_id: category.value || categories.data?.[0]?.id, amount: null, spent_on: isoDate(), method: 'cash', description: '' });
const save = () => run(async () => {
    const f = form.value;
    await (f.id ? api.put(`/expenses/${f.id}`, f) : api.post('/expenses', f, { once: f.key }));
    form.value = null;
    list.reload();
}, 'Expense saved');
const removing = ref(null);
const remove = () => run(async () => {
    await api.delete(`/expenses/${removing.value.id}`);
    removing.value = null;
    list.reload();
}, 'Expense deleted');
const managing = ref(false);
const newName = ref('');
const saveCategory = (c) => run(async () => {
    await (c ? api.put(`/expense-categories/${c.id}`, { name: c.name }) : api.post('/expense-categories', { name: newName.value }));
    newName.value = '';
    categories.reload();
}, 'Category saved');
const removeCategory = (c) => run(async () => {
    await api.delete(`/expense-categories/${c.id}`);
    categories.reload();
}, 'Category deleted');
</script>
<template>
    <div class="p-4 lg:p-6">
        <PageHead title="Expenses"><button class="btn" @click="managing = true">Categories</button><button class="btn btn-main" @click="add">Add expense</button></PageHead>
        <div class="mb-4 flex flex-wrap items-center gap-2"><DateRange v-model="range" /><select v-model="category" class="input !w-auto" aria-label="Category"><option value="">All categories</option><option v-for="c in categories.data" :key="c.id" :value="c.id">{{ c.name }}</option></select><p v-if="list.data" class="ml-auto text-lg">Total <strong>{{ rs(list.data.total) }}</strong></p></div>
        <DataTable :rows="list.data?.data" :loading="list.loading" :error="list.error" empty="No expenses in this period." :columns="[{ key: 'category', label: 'Category' }, { key: 'spent_on', label: 'Date', type: 'date' }, { key: 'description', label: 'Description' }, { key: 'method', label: 'Paid by' }, { key: 'user', label: 'Added by' }, { key: 'amount', label: 'Amount', type: 'money' }]" @retry="list.reload">
            <template #category="{ row }">{{ row.category.name }}</template><template #method="{ row }">{{ PAYMENTS[row.method] }}</template><template #user="{ row }">{{ row.user?.name }}</template>
            <template #actions="{ row }"><button class="btn btn-small" @click="form = { id: row.id, expense_category_id: row.expense_category_id, amount: row.amount, spent_on: row.spent_on, method: row.method, description: row.description }">Edit</button> <button class="btn btn-small text-chilli" @click="removing = row">Delete</button></template>
        </DataTable>
        <Pager v-model="page" :data="list.data" />
        <Modal v-if="form" :title="form.id ? 'Edit expense' : 'Add expense'" @close="form = null"><form id="expense" class="space-y-4" @submit.prevent="save"><Field v-model="form.amount" label="Amount (Rs)" type="number" min="0.01" required /><Field v-model="form.expense_category_id" label="Category" :options="categories.data ?? []" required /><div class="grid grid-cols-2 gap-3"><Field v-model="form.spent_on" label="Date" type="date" :max="isoDate()" required /><Field v-model="form.method" label="Paid by" :options="PAYMENTS" /></div><Field v-model="form.description" label="Description (optional)" maxlength="255" /><p class="text-sm text-soft">Do not enter stock purchases here. Add them in Purchases, or profit will count them twice.</p></form><template #footer><button form="expense" class="btn btn-main" :disabled="busy">Save expense</button></template></Modal>
        <Modal v-if="managing" title="Expense categories" @close="managing = false; list.reload()"><form class="mb-4 flex gap-2" @submit.prevent="saveCategory()"><input v-model="newName" class="input" placeholder="New category" aria-label="New category" maxlength="100" required /><button class="btn btn-main" :disabled="busy">Add</button></form><div v-for="c in categories.data" :key="c.id" class="mb-2 flex gap-2"><input v-model="c.name" class="input" :aria-label="`Rename ${c.name}`" maxlength="100" @change="saveCategory(c)" /><button class="btn text-chilli" :disabled="busy || c.expenses_count > 0" @click="removeCategory(c)">Delete</button></div></Modal>
        <Confirm v-if="removing" title="Delete this expense?" action="Delete expense" :busy="busy" @close="removing = null" @yes="remove">{{ removing.category.name }}, {{ rs(removing.amount) }}. Profit for that day will change.</Confirm>
    </div>
</template>
