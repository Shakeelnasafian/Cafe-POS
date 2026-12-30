<script setup>
import { computed, ref } from 'vue';
import DataTable from '../components/DataTable.vue';
import Field from '../components/Field.vue';
import PageHead from '../components/PageHead.vue';
import RecipeEditor from '../components/RecipeEditor.vue';
import { api } from '../lib/api';
import { number } from '../lib/format';
import { useLoad } from '../lib/ui';

const list = useLoad(() => api.get('/recipes'));
const search = ref('');
const missing = ref(false);
const rows = computed(() => list.data?.data.filter((r) => r.name.toLowerCase().includes(search.value.toLowerCase()) && (!missing.value || !r.items.length) && (!guessed.value || r.is_estimate)));
const guessed = ref(false);
const estimates = computed(() => list.data?.data.filter((r) => r.is_estimate).length);
const editing = ref(null);
</script>
<template>
    <div class="p-4 lg:p-6">
        <PageHead title="Recipes" />
        <div class="mb-4 flex flex-wrap items-center gap-2"><input v-model="search" type="search" class="input sm:!w-64" placeholder="Search recipes" aria-label="Search recipes" /><Field v-model="missing" type="checkbox" label="Without a recipe only" /><Field v-if="estimates" v-model="guessed" type="checkbox" label="Estimates only" /></div>
        <p v-if="estimates" class="mb-4 rounded-lg bg-mango-soft p-3">{{ estimates }} {{ estimates === 1 ? 'recipe is' : 'recipes are' }} an estimate. Stock and profit are only as good as these amounts, so open each one, correct it and save.</p>
        <DataTable :rows="rows" :loading="list.loading" :error="list.error" clickable empty="Nothing matches. Products and extras appear here once they are added." :columns="[{ key: 'name', label: 'Product or extra' }, { key: 'items', label: 'Ingredients' }, { key: 'price', label: 'Price', type: 'money' }, { key: 'cost', label: 'Cost', type: 'money' }, { key: 'profit', label: 'Profit', type: 'money' }]" @open="editing = { type: $event.type, id: $event.id }" @retry="list.reload">
            <template #items="{ row }"><span v-if="row.is_estimate" class="tag mr-2 bg-mango-soft">Estimate</span><span v-if="row.items.length" class="text-sm">{{ row.items.map((i) => `${i.name} ${number(i.quantity)} ${i.base_unit}`).join(', ') }}</span><span v-else class="tag bg-mango-soft">No recipe: stock is not deducted</span></template>
        </DataTable>
        <RecipeEditor v-if="editing" :target="editing" @close="editing = null" @saved="editing = null; list.reload()" />
    </div>
</template>
