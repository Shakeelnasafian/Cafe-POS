<script setup>
import { computed, ref } from 'vue';
import { api } from '../lib/api';
import { rs } from '../lib/format';
import { useAction, useLoad } from '../lib/ui';
import Icon from './Icon.vue';
import Modal from './Modal.vue';

const props = defineProps({ target: { type: Object, required: true } }); // { type: 'variant' | 'extra', id }
const emit = defineEmits(['close', 'saved']);
const rows = ref([]);
const page = useLoad(async () => {
    const [recipes, stock] = await Promise.all([api.get('/recipes'), api.get('/inventory')]);
    const recipe = recipes.data.find((r) => r.type === props.target.type && r.id === props.target.id);
    rows.value = recipe.items.map((i) => ({ inventory_item_id: i.inventory_item_id, quantity: i.quantity }));
    return { recipe, others: recipes.data.filter((r) => r.items.length && r !== recipe), stock: Object.fromEntries(stock.data.map((s) => [s.id, s])), list: stock.data };
});
const costOf = (r) => (page.data.stock[r.inventory_item_id]?.cost_per_base ?? 0) * (r.quantity || 0);
const cost = computed(() => rows.value.reduce((sum, r) => sum + costOf(r), 0));
const baseUnit = (id) => ({ g: 'grams', ml: 'ml', pcs: 'pieces', bottle: 'bottles' })[page.data.stock[id]?.base_unit] ?? '';
const copy = (event) => {
    const from = page.data.others[event.target.value];
    if (from) rows.value = from.items.map((i) => ({ inventory_item_id: i.inventory_item_id, quantity: i.quantity }));
};
const { busy, run } = useAction();
const save = () => run(async () => {
    await api.put(`/recipes/${props.target.type}/${props.target.id}`, { items: rows.value });
    emit('saved');
}, 'Recipe saved');
</script>
<template>
    <Modal wide :title="page.data ? `Recipe: ${page.data.recipe.name}` : 'Recipe'" @close="emit('close')">
        <p v-if="page.error">{{ page.error }}</p>
        <p v-else-if="!page.data" class="text-soft">Loading</p>
        <p v-else-if="!page.data.list.length">Add your ingredients in Inventory first, then come back to build the recipe.</p>
        <form v-else id="recipe" @submit.prevent="save">
            <p v-if="page.data.recipe.is_estimate" class="mb-3 rounded-lg bg-mango-soft p-3">These are typical amounts, not your kitchen's. Correct them, then save to confirm.</p>
            <p class="mb-3 text-soft">What one serving uses. This is deducted from stock each time it is sold.</p>
            <select v-if="!rows.length && page.data.others.length" class="input mb-3" aria-label="Copy a recipe" @change="copy"><option value="">Copy another recipe and change it</option><option v-for="(o, i) in page.data.others" :key="o.type + o.id" :value="i">{{ o.name }}</option></select>
            <div v-for="(r, i) in rows" :key="i" class="mb-2 grid grid-cols-[1fr_auto] gap-2 border-b border-line pb-2 sm:grid-cols-[1fr_12rem_6rem_auto] sm:items-center sm:border-0 sm:pb-0">
                <select v-model="r.inventory_item_id" class="input" aria-label="Ingredient" required><option v-for="s in page.data.list" :key="s.id" :value="s.id" :disabled="rows.some((x) => x !== r && x.inventory_item_id === s.id)">{{ s.name }}</option></select>
                <button type="button" class="btn btn-quiet w-11 !px-0 sm:order-last" aria-label="Remove ingredient" @click="rows.splice(i, 1)"><Icon name="close" /></button>
                <div class="flex items-center gap-2"><input v-model.number="r.quantity" type="number" step="any" min="0.001" inputmode="decimal" class="input" aria-label="Quantity" required /><span class="w-16 text-sm">{{ baseUnit(r.inventory_item_id) }}</span></div>
                <span class="self-center text-right">{{ rs(Math.round(costOf(r) * 100) / 100) }}</span>
            </div>
            <button type="button" class="btn btn-small mt-1" @click="rows.push({ inventory_item_id: null, quantity: null })"><Icon name="plus" />Add ingredient</button>
            <dl class="mt-5 flex flex-wrap gap-x-8 gap-y-1 border-t border-line pt-4"><div>Cost <strong>{{ rs(Math.round(cost * 100) / 100) }}</strong></div><div>Selling price <strong>{{ rs(page.data.recipe.price) }}</strong></div><div>Profit <strong :class="{ 'text-chilli': cost > page.data.recipe.price }">{{ rs(Math.round((page.data.recipe.price - cost) * 100) / 100) }}</strong></div></dl>
        </form>
        <template #footer><button form="recipe" class="btn btn-main" :disabled="busy || !page.data">Save recipe</button></template>
    </Modal>
</template>
