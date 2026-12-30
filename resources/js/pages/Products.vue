<script setup>
import { computed, ref } from 'vue';
import Confirm from '../components/Confirm.vue';
import DataTable from '../components/DataTable.vue';
import Field from '../components/Field.vue';
import Icon from '../components/Icon.vue';
import Modal from '../components/Modal.vue';
import PageHead from '../components/PageHead.vue';
import RecipeEditor from '../components/RecipeEditor.vue';
import { api } from '../lib/api';
import { amount, rs } from '../lib/format';
import { useAction, useLoad } from '../lib/ui';

const tab = ref('products');
const list = useLoad(async () => {
    const [products, categories, extras] = await Promise.all([api.get('/products'), api.get('/categories'), api.get('/extras')]);
    return { products: products.data, categories: categories.data, extras: extras.data };
});
const search = ref('');
const category = ref('');
const rows = computed(() => list.data?.products.filter((p) => p.name.toLowerCase().includes(search.value.toLowerCase()) && (!category.value || p.category_id === category.value)));
const { busy, run } = useAction();

const form = ref(null);
const picture = ref(null);
const edit = (p) => {
    picture.value = null;
    form.value = p ? JSON.parse(JSON.stringify(p)) : { name: '', category_id: category.value || list.data.categories[0]?.id, description: '', is_available: true, extras: [], variants: [{ name: 'Regular', price: null, purchase_price: null }] };
};
const recipe = ref(null);
const save = (thenRecipe) => run(async () => {
    const f = form.value;
    const { data } = await (f.id ? api.put(`/products/${f.id}`, f) : api.post('/products', f));
    // From here on the product exists, so a failed picture upload must not create it again.
    form.value.id = data.id;
    form.value.variants = data.variants;
    if (picture.value) {
        const body = new FormData();
        body.append('image', picture.value);
        await api.post(`/products/${data.id}/image`, body, { timeout: 60000 });
    }
    form.value = null;
    if (thenRecipe) recipe.value = { type: 'variant', id: data.variants[0].id };
    list.reload();
}, 'Product saved');

const small = ref(null); // a category or an extra
const addExtra = () => (small.value = { kind: 'extras', name: '', price: null, is_available: true, for_size: null });
const addCategory = () => (small.value = { kind: 'categories', name: '', sort: list.data.categories.length });
const saveSmall = () => run(async () => {
    const { kind, id, ...body } = small.value;
    await (id ? api.put(`/${kind}/${id}`, body) : api.post(`/${kind}`, body));
    small.value = null;
    list.reload();
}, 'Saved');
const removing = ref(null);
const remove = () => run(async () => {
    await api.delete(`/${removing.value.kind}/${removing.value.id}`);
    removing.value = null;
    list.reload();
}, 'Deleted');
</script>
<template>
    <div class="p-4 lg:p-6">
        <PageHead title="Products">
            <button v-if="tab === 'products'" class="btn btn-main" :disabled="!list.data" @click="list.data.categories.length ? edit() : addCategory()">Add product</button>
            <button v-else-if="tab === 'categories'" class="btn btn-main" @click="addCategory">Add category</button>
            <button v-else class="btn btn-main" @click="addExtra">Add extra</button>
        </PageHead>
        <div class="mb-4 flex flex-wrap gap-2">
            <button v-for="t in ['products', 'categories', 'extras']" :key="t" class="choice capitalize" :aria-pressed="tab === t" @click="tab = t">{{ t }}</button>
            <template v-if="tab === 'products'">
                <input v-model="search" type="search" class="input sm:!w-60" placeholder="Search products" aria-label="Search products" />
                <select v-model="category" class="input !w-auto" aria-label="Category"><option value="">All categories</option><option v-for="c in list.data?.categories" :key="c.id" :value="c.id">{{ c.name }}</option></select>
            </template>
        </div>

        <DataTable v-if="tab === 'products'" :rows="rows" :loading="list.loading" :error="list.error" clickable empty="No products yet. Start with a category, then add what you sell." :columns="[{ key: 'name', label: 'Product' }, { key: 'category', label: 'Category' }, { key: 'price', label: 'Price', type: 'money' }, { key: 'cost', label: 'Cost', type: 'money' }, { key: 'profit', label: 'Profit', type: 'money' }, { key: 'state', label: 'Status' }]" @open="edit" @retry="list.reload">
            <template #name="{ row }"><span class="flex items-center gap-3"><img v-if="row.image" :src="row.image" alt="" class="size-10 rounded object-cover" />{{ row.name }}</span></template>
            <template v-for="k in ['price', 'cost', 'profit']" :key="k" #[k]="{ row }"><span v-for="v in row.variants" :key="v.id" class="block"><span v-if="k === 'price' && row.variants.length > 1" class="mr-2 text-soft">{{ v.name }}</span>{{ k === 'price' && !v.price ? 'Deals only' : amount(v[k]) }}</span></template>
            <template #state="{ row }"><span class="tag" :class="row.is_available ? 'bg-leaf-soft text-leaf' : 'bg-line'">{{ row.is_available ? 'On sale' : 'Off' }}</span><span v-if="row.variants.some((v) => !v.has_recipe)" class="tag ml-1 bg-mango-soft">No recipe</span></template>
        </DataTable>
        <DataTable v-else-if="tab === 'categories'" :rows="list.data?.categories" :error="list.error" empty="Add a category such as Pizza or Rolls." :columns="[{ key: 'name', label: 'Category' }, { key: 'products_count', label: 'Products', type: 'number' }, { key: 'sort', label: 'Order on the menu', type: 'number' }]">
            <template #actions="{ row }"><button class="btn btn-small" @click="small = { kind: 'categories', id: row.id, name: row.name, sort: row.sort }">Edit</button> <button class="btn btn-small text-chilli" @click="removing = { kind: 'categories', ...row }">Delete</button></template>
        </DataTable>
        <DataTable v-else :rows="list.data?.extras" :error="list.error" empty="Extras are add-ons such as extra cheese. Add one, then tick it on the products that offer it." :columns="[{ key: 'name', label: 'Extra' }, { key: 'price', label: 'Price', type: 'money' }, { key: 'cost', label: 'Cost', type: 'money' }, { key: 'state', label: 'Status' }]">
            <template #name="{ row }">{{ row.name }}{{ row.for_size ? ` (${row.for_size})` : '' }}</template>
            <template #state="{ row }"><span class="tag" :class="row.is_available ? 'bg-leaf-soft text-leaf' : 'bg-line'">{{ row.is_available ? 'On sale' : 'Off' }}</span><span v-if="!row.has_recipe" class="tag ml-1 bg-mango-soft">No recipe</span></template>
            <template #actions="{ row }"><button class="btn btn-small" @click="recipe = { type: 'extra', id: row.id }">Recipe</button> <button class="btn btn-small" @click="small = { kind: 'extras', id: row.id, name: row.name, price: row.price, is_available: row.is_available, for_size: row.for_size }">Edit</button> <button class="btn btn-small text-chilli" @click="removing = { kind: 'extras', ...row }">Delete</button></template>
        </DataTable>

        <Modal v-if="form" wide :title="form.id ? form.name : 'Add product'" @close="form = null">
            <form id="product" class="space-y-5" @submit.prevent="save(false)">
                <div class="grid gap-4 sm:grid-cols-2">
                    <Field v-model="form.name" label="Name" maxlength="150" required />
                    <Field v-model="form.category_id" label="Category" :options="list.data.categories" required />
                    <Field v-model="form.description" class="sm:col-span-2" label="Description (optional)" maxlength="1000" />
                    <div class="sm:col-span-2"><label class="label" for="picture">Picture (optional)</label><div class="flex items-center gap-3"><img v-if="form.image" :src="form.image" alt="" class="size-16 rounded-lg object-cover" /><input id="picture" type="file" accept="image/jpeg,image/png,image/webp" class="input py-2" @change="picture = $event.target.files[0]" /></div></div>
                </div>
                <fieldset>
                    <legend class="label">Sizes and prices</legend>
                    <div class="space-y-2">
                        <div v-for="(v, i) in form.variants" :key="i" class="grid grid-cols-2 items-end gap-2 border-b border-line pb-3 sm:grid-cols-[1fr_1fr_1fr_auto] sm:border-0 sm:pb-0">
                            <Field v-model="v.name" label="Size" :aria-label="`Size ${i + 1} name`" maxlength="60" required />
                            <Field v-model="v.price" label="Selling price" :aria-label="`Size ${i + 1} selling price`" type="number" min="0" required />
                            <Field v-model="v.purchase_price" label="Purchase price" :aria-label="`Size ${i + 1} purchase price`" type="number" min="0" />
                            <span class="flex justify-end"><button v-if="v.id" type="button" class="btn" @click="recipe = { type: 'variant', id: v.id }">Recipe</button><button type="button" class="btn btn-quiet w-11 !px-0" :disabled="form.variants.length === 1" :aria-label="`Remove ${v.name}`" @click="form.variants.splice(i, 1)"><Icon name="close" /></button></span>
                        </div>
                    </div>
                    <button type="button" class="btn btn-small mt-2" @click="form.variants.push({ name: '', price: null, purchase_price: null })"><Icon name="plus" />Add a size</button>
                    <p class="mt-2 text-sm text-soft">Use "Regular" when there is only one size. Purchase price is the cost only while there is no recipe. A selling price of 0 means it is sold only inside deals.</p>
                </fieldset>
                <fieldset v-if="list.data.extras.length"><legend class="label">Extras offered</legend><div class="grid gap-x-4 sm:grid-cols-2"><label v-for="e in list.data.extras" :key="e.id" class="flex min-h-11 items-center gap-3"><input v-model="form.extras" type="checkbox" :value="e.id" class="size-5 accent-leaf" />{{ e.name }}{{ e.for_size ? ` (${e.for_size})` : '' }} <span class="text-soft">{{ rs(e.price) }}</span></label></div></fieldset>
                <Field v-model="form.is_available" type="checkbox" label="On sale now" />
            </form>
            <template #footer><button v-if="form.id" class="btn mr-auto text-chilli" @click="removing = { kind: 'products', id: form.id, name: form.name }; form = null">Delete</button><button v-if="!form.id" class="btn" :disabled="busy" @click="save(true)">Save and add recipe</button><button form="product" class="btn btn-main" :disabled="busy">Save product</button></template>
        </Modal>
        <Modal v-if="small" :title="small.kind === 'extras' ? 'Extra' : 'Category'" @close="small = null">
            <form id="small" class="space-y-4" @submit.prevent="saveSmall">
                <Field v-model="small.name" label="Name" maxlength="100" required />
                <template v-if="small.kind === 'extras'"><Field v-model="small.price" label="Selling price" type="number" min="0" required /><Field v-model="small.for_size" label="Only for this size (optional)" maxlength="60" hint="Such as Large. Add one extra per size when the price depends on the size." /><Field v-model="small.is_available" type="checkbox" label="On sale now" /></template>
                <Field v-else v-model="small.sort" label="Order on the menu" type="number" min="0" hint="Smaller numbers come first" />
            </form>
            <template #footer><button form="small" class="btn btn-main" :disabled="busy">Save</button></template>
        </Modal>
        <RecipeEditor v-if="recipe" :target="recipe" @close="recipe = null" @saved="recipe = null; list.reload()" />
        <Confirm v-if="removing" :title="`Delete ${removing.name}?`" action="Delete" :busy="busy" @close="removing = null" @yes="remove">It can no longer be sold. Past sales and reports keep it.</Confirm>
    </div>
</template>
