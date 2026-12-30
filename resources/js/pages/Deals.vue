<script setup>
import { computed, ref } from 'vue';
import Confirm from '../components/Confirm.vue';
import DataTable from '../components/DataTable.vue';
import Field from '../components/Field.vue';
import Icon from '../components/Icon.vue';
import Modal from '../components/Modal.vue';
import PageHead from '../components/PageHead.vue';
import { api } from '../lib/api';
import { rs } from '../lib/format';
import { useAction, useLoad } from '../lib/ui';

const list = useLoad(async () => {
    const [deals, products] = await Promise.all([api.get('/deals'), api.get('/products')]);
    const variants = products.data.flatMap((p) => p.variants.map((v) => ({ id: v.id, name: v.name === 'Regular' ? p.name : `${p.name} (${v.name})`, price: v.price, cost: v.cost, size: v.name, category: p.category_id })));
    return { deals: deals.data, variants, byId: Object.fromEntries(variants.map((v) => [v.id, v])) };
});
const { busy, run } = useAction();
const form = ref(null);
const picture = ref(null);
const edit = (d) => {
    picture.value = null;
    form.value = d ? JSON.parse(JSON.stringify(d)) : { name: '', description: '', price: null, is_available: true, items: [{ product_variant_id: null, quantity: 1 }] };
};
// A buyer can choose between products of the same category and size, such as any Large pizza.
const alternatives = (i) => {
    const usual = list.data.byId[i.product_variant_id];
    return usual ? list.data.variants.filter((v) => v.category === usual.category && v.size === usual.size) : [];
};
const letBuyerChoose = (i, yes) => {
    i.options = yes ? alternatives(i).map((v) => v.id) : [];
    i.label = yes ? i.label || `${list.data.byId[i.product_variant_id].size} ` : null;
};
const total = (key) => form.value.items.reduce((n, i) => n + (list.data.byId[i.product_variant_id]?.[key] ?? 0) * (i.quantity || 0), 0);
const cost = computed(() => Math.round(total('cost') * 100) / 100);
const save = () => run(async () => {
    const f = form.value;
    const { data } = await (f.id ? api.put(`/deals/${f.id}`, f) : api.post('/deals', f));
    form.value.id = data.id;
    if (picture.value) {
        const body = new FormData();
        body.append('image', picture.value);
        await api.post(`/deals/${data.id}/image`, body, { timeout: 60000 });
    }
    form.value = null;
    list.reload();
}, 'Deal saved');
const removing = ref(null);
const remove = () => run(async () => {
    await api.delete(`/deals/${removing.value.id}`);
    removing.value = null;
    list.reload();
}, 'Deal deleted');
</script>
<template>
    <div class="p-4 lg:p-6">
        <PageHead title="Deals"><button class="btn btn-main" :disabled="!list.data" @click="edit()">Add deal</button></PageHead>
        <DataTable :rows="list.data?.deals" :loading="list.loading" :error="list.error" clickable empty="No deals yet. A deal sells several products together at one price." :columns="[{ key: 'name', label: 'Deal' }, { key: 'items', label: 'Contains' }, { key: 'price', label: 'Price', type: 'money' }, { key: 'cost', label: 'Cost', type: 'money' }, { key: 'profit', label: 'Profit', type: 'money' }, { key: 'state', label: 'Status' }]" @open="edit" @retry="list.reload">
            <template #items="{ row }">{{ row.items.map((i) => `${i.quantity} ${i.name}`).join(', ') }}</template>
            <template #state="{ row }"><span class="tag" :class="row.is_available ? 'bg-leaf-soft text-leaf' : 'bg-line'">{{ row.is_available ? 'On sale' : 'Off' }}</span></template>
        </DataTable>
        <Modal v-if="form" wide :title="form.id ? form.name : 'Add deal'" @close="form = null">
            <form id="deal" class="space-y-5" @submit.prevent="save">
                <div class="grid gap-4 sm:grid-cols-2"><Field v-model="form.name" label="Name" maxlength="150" required /><Field v-model="form.price" label="Deal price" type="number" min="0" required /><div class="sm:col-span-2"><label class="label" for="picture">Picture (optional)</label><input id="picture" type="file" accept="image/jpeg,image/png,image/webp" class="input py-2" @change="picture = $event.target.files[0]" /></div></div>
                <fieldset>
                    <legend class="label">Products in this deal</legend>
                    <div v-for="(i, n) in form.items" :key="n" class="mb-2 grid grid-cols-[1fr_5rem_auto] gap-2">
                        <select v-model="i.product_variant_id" class="input" aria-label="Product" required @change="i.options = []; i.label = null"><option v-for="v in list.data.variants" :key="v.id" :value="v.id" :disabled="form.items.some((x) => x !== i && x.product_variant_id === v.id)">{{ v.name }}</option></select>
                        <input v-model.number="i.quantity" type="number" min="1" step="1" class="input" aria-label="Quantity" required />
                        <button type="button" class="btn btn-quiet w-11 !px-0" :disabled="form.items.length === 1" aria-label="Remove product" @click="form.items.splice(n, 1)"><Icon name="close" /></button>
                        <div v-if="alternatives(i).length > 1" class="col-span-3">
                            <Field :model-value="!!i.options?.length" type="checkbox" label="The buyer chooses which one" @update:model-value="letBuyerChoose(i, $event)" />
                            <div v-if="i.options?.length" class="mb-3 rounded-lg border border-line p-3">
                                <Field v-model="i.label" label="Called on the menu" placeholder="Large Pizza" maxlength="100" required />
                                <div class="mt-2 grid gap-x-4 sm:grid-cols-2"><label v-for="v in alternatives(i)" :key="v.id" class="flex min-h-11 items-center gap-3"><input v-model="i.options" type="checkbox" :value="v.id" :disabled="v.id === i.product_variant_id" class="size-5 accent-leaf" />{{ v.name }}</label></div>
                            </div>
                        </div>
                    </div>
                    <button type="button" class="btn btn-small" @click="form.items.push({ product_variant_id: null, quantity: 1 })"><Icon name="plus" />Add product</button>
                </fieldset>
                <dl class="flex flex-wrap gap-x-8 gap-y-1 border-t border-line pt-4"><div>Bought separately <strong>{{ rs(total('price')) }}</strong></div><div>Cost <strong>{{ rs(cost) }}</strong></div><div>Profit <strong :class="{ 'text-chilli': cost > form.price }">{{ rs(Math.round(((form.price || 0) - cost) * 100) / 100) }}</strong></div></dl>
                <Field v-model="form.is_available" type="checkbox" label="On sale now" />
            </form>
            <template #footer><button v-if="form.id" class="btn mr-auto text-chilli" @click="removing = form; form = null">Delete</button><button form="deal" class="btn btn-main" :disabled="busy">Save deal</button></template>
        </Modal>
        <Confirm v-if="removing" :title="`Delete ${removing.name}?`" action="Delete deal" :busy="busy" @close="removing = null" @yes="remove">It can no longer be sold. Past sales and reports keep it.</Confirm>
    </div>
</template>
