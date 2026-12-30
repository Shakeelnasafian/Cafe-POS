<script setup>
import { computed, ref, watch } from 'vue';
import BillPaper from '../components/BillPaper.vue';
import Checkout from '../components/Checkout.vue';
import Icon from '../components/Icon.vue';
import Modal from '../components/Modal.vue';
import PrintButtons from '../components/PrintButtons.vue';
import { lineKey, totals, unitPrice } from '../lib/cart';
import { amount, rs } from '../lib/format';
import { useCatalog } from '../stores/catalog';

const catalog = useCatalog();
catalog.load().catch(() => {});

const category = ref('all');
const search = ref('');
const tabs = computed(() => [
    { id: 'all', name: 'All' },
    ...(catalog.data?.deals.length ? [{ id: 'deals', name: 'Deals' }] : []),
    ...(catalog.data?.categories.filter((c) => catalog.data.products.some((p) => p.category_id === c.id)) ?? []),
]);
const tiles = computed(() => {
    if (!catalog.data) return [];
    const text = search.value.trim().toLowerCase();
    const deals = catalog.data.deals.map((d) => ({ ...d, type: 'deal', from: d.price, group: 'deals' }));
    const order = Object.fromEntries(catalog.data.categories.map((c, i) => [c.id, i]));
    const products = catalog.data.products
        .map((p) => ({ ...p, type: 'product', from: Math.min(...p.variants.map((v) => v.price)), group: p.category_id }))
        .sort((a, b) => order[a.group] - order[b.group]);
    return [...deals, ...products].filter((t) => (text ? t.name.toLowerCase().includes(text) : category.value === 'all' || t.group === category.value));
});

// The open bill survives a reload or a closed app.
const readCart = () => {
    try {
        return JSON.parse(localStorage.getItem('cart')) ?? [];
    } catch {
        return [];
    }
};
const lines = ref(readCart());
watch(lines, (v) => localStorage.setItem('cart', JSON.stringify(v)), { deep: true });
const sum = computed(() => totals(lines.value));
const count = computed(() => lines.value.reduce((n, l) => n + l.quantity, 0));

const choosing = ref(null);
function tap(tile) {
    if (tile.type === 'deal') return add({ type: 'deal', id: tile.id, name: tile.name, price: tile.price, extras: [], contents: tile.contents });
    if (tile.variants.length === 1 && !tile.extras.length) return addProduct(tile, tile.variants[0], []);
    choosing.value = { tile, variant: tile.variants[0], extras: {}, quantity: 1 };
}
function addProduct(tile, variant, extras, quantity = 1) {
    add({ type: 'product', id: variant.id, name: variant.name === 'Regular' ? tile.name : `${tile.name} (${variant.name})`, price: variant.price, extras, contents: null }, quantity);
}
function add(line, quantity = 1) {
    const key = lineKey(line.type, line.id, line.extras);
    const same = lines.value.find((l) => l.key === key);
    if (same) same.quantity += quantity;
    else lines.value.push({ ...line, key, quantity });
}
function addChosen() {
    const { tile, variant, extras, quantity } = choosing.value;
    addProduct(tile, variant, tile.extras.filter((e) => extras[e.id]).map((e) => ({ ...e, quantity: extras[e.id] })), quantity);
    choosing.value = null;
}
const chosenPrice = computed(() => {
    const c = choosing.value;
    return c && (c.variant.price + c.tile.extras.reduce((n, e) => n + e.price * (c.extras[e.id] ?? 0), 0)) * c.quantity;
});
function change(line, by) {
    line.quantity += by;
    if (line.quantity < 1) lines.value.splice(lines.value.indexOf(line), 1);
}

const cartOpen = ref(false);
const paying = ref(false);
const result = ref(null);
function finished(outcome) {
    paying.value = false;
    cartOpen.value = false;
    lines.value = [];
    result.value = outcome;
}
// After a price change, bring the open bill in line with the new menu.
function reprice() {
    for (const line of [...lines.value]) {
        const source = line.type === 'deal' ? catalog.data.deals.find((d) => d.id === line.id) : catalog.data.products.flatMap((p) => p.variants.map((v) => ({ ...v, extras: p.extras }))).find((v) => v.id === line.id);
        if (!source) {
            lines.value.splice(lines.value.indexOf(line), 1);
            continue;
        }
        line.price = source.price;
        line.extras = line.extras.map((e) => ({ ...e, price: source.extras?.find((x) => x.id === e.id)?.price ?? e.price }));
    }
}
</script>

<template>
    <div class="flex h-full">
        <section class="flex min-w-0 flex-1 flex-col">
            <div class="shrink-0 space-y-3 px-4 pt-4 pb-3">
                <div class="relative"><Icon name="search" class="absolute top-2.5 left-3 text-soft" /><input v-model="search" type="search" class="input !pl-11" placeholder="Search the menu" aria-label="Search the menu" /></div>
                <div v-if="!search" class="-mx-4 flex gap-2 overflow-x-auto px-4 pb-1">
                    <button v-for="t in tabs" :key="t.id" class="choice shrink-0" :aria-pressed="category === t.id" @click="category = t.id">{{ t.name }}</button>
                </div>
            </div>
            <div class="min-h-0 flex-1 overflow-y-auto px-4 pb-28 lg:pb-6">
                <p v-if="!catalog.data" class="py-16 text-center text-soft">{{ catalog.loading ? 'Loading the menu' : 'The menu is not on this device yet. Connect to the internet once to load it.' }}</p>
                <p v-else-if="!tiles.length" class="py-16 text-center text-soft">{{ search ? `Nothing on the menu matches "${search}".` : 'Nothing to sell yet. Add products from the Products page.' }}</p>
                <div class="grid grid-cols-2 gap-3 sm:grid-cols-[repeat(auto-fill,minmax(10.5rem,1fr))]">
                    <button v-for="t in tiles" :key="t.type + t.id" class="flex flex-col overflow-hidden rounded-xl border border-line bg-white text-left active:border-leaf active:bg-leaf-soft" @click="tap(t)">
                        <img v-if="t.image" :src="t.image" alt="" loading="lazy" class="aspect-[3/2] w-full object-cover" />
                        <span v-else class="h-2 w-full" :class="t.type === 'deal' ? 'bg-mango' : 'bg-leaf'" />
                        <span class="flex flex-1 flex-col justify-between gap-2 p-3">
                            <span><span class="block leading-tight font-bold">{{ t.name }}</span><span v-if="t.type === 'deal'" class="mt-1 block text-sm leading-tight text-soft">{{ t.contents.map((c) => `${c.quantity} ${c.name}`).join(', ') }}</span></span>
                            <span class="font-semibold text-leaf">{{ t.variants?.length > 1 ? 'From ' : '' }}{{ rs(t.from) }}</span>
                        </span>
                    </button>
                </div>
            </div>
        </section>

        <aside class="w-full flex-col lg:static lg:flex lg:w-96 lg:shrink-0 lg:border-l lg:border-line lg:bg-leaf-soft lg:p-4" :class="cartOpen ? 'fixed inset-0 z-40 flex bg-leaf-soft p-3' : 'hidden'" aria-label="Current bill">
            <div class="flex min-h-0 flex-1 flex-col bg-white torn">
                <header class="flex shrink-0 items-center justify-between px-4 pt-3 pb-2">
                    <h2>Current bill</h2>
                    <div class="flex">
                        <button v-if="lines.length" class="btn btn-quiet btn-small text-chilli" @click="lines = []">Clear</button>
                        <button class="btn btn-small lg:hidden" @click="cartOpen = false">Back to menu</button>
                    </div>
                </header>
                <p v-if="!lines.length" class="flex-1 px-4 py-10 text-center text-soft">Tap an item to start a bill.</p>
                <ul v-else class="min-h-0 flex-1 overflow-y-auto px-4">
                    <li v-for="l in lines" :key="l.key" class="border-t border-dashed border-line py-3">
                        <div class="flex justify-between gap-3"><span class="font-semibold">{{ l.name }}</span><span class="font-semibold">{{ amount(unitPrice(l) * l.quantity) }}</span></div>
                        <p v-for="e in l.extras" :key="e.id" class="text-sm text-soft">+ {{ e.quantity > 1 ? `${e.quantity} x ` : '' }}{{ e.name }}</p>
                        <div class="mt-2 flex items-center gap-1">
                            <button class="btn btn-small w-11 !px-0" :aria-label="`One less ${l.name}`" @click="change(l, -1)"><Icon name="minus" /></button>
                            <span class="w-10 text-center text-lg font-bold">{{ l.quantity }}</span>
                            <button class="btn btn-small w-11 !px-0" :aria-label="`One more ${l.name}`" @click="change(l, 1)"><Icon name="plus" /></button>
                            <span class="ml-2 text-sm text-soft">{{ amount(unitPrice(l)) }} each</span>
                            <button class="btn btn-quiet btn-small ml-auto w-11 !px-0 text-soft" :aria-label="`Remove ${l.name}`" @click="change(l, -l.quantity)"><Icon name="close" /></button>
                        </div>
                    </li>
                </ul>
                <div class="shrink-0 px-4 pt-3 pb-2">
                    <button class="flex min-h-16 w-full items-center justify-between rounded-xl bg-mango px-5 text-xl font-bold text-ink active:translate-y-px disabled:opacity-50" :disabled="!lines.length" @click="paying = true"><span>Take payment</span><span>{{ rs(sum.total) }}</span></button>
                </div>
            </div>
        </aside>

        <button v-if="count && !cartOpen" class="fixed inset-x-3 bottom-[calc(4rem+env(safe-area-inset-bottom))] z-30 flex min-h-14 items-center justify-between rounded-xl bg-mango px-5 text-lg font-bold shadow-lg lg:hidden" @click="cartOpen = true"><span>See bill ({{ count }})</span><span>{{ rs(sum.total) }}</span></button>

        <Modal v-if="choosing" :title="choosing.tile.name" @close="choosing = null">
            <fieldset v-if="choosing.tile.variants.length > 1" class="mb-5">
                <legend class="label">Size</legend>
                <div class="grid grid-cols-2 gap-2 sm:grid-cols-3"><button v-for="v in choosing.tile.variants" :key="v.id" class="choice py-2" :aria-pressed="choosing.variant.id === v.id" @click="choosing.variant = v">{{ v.name }}<span class="block text-sm font-normal">{{ rs(v.price) }}</span></button></div>
            </fieldset>
            <fieldset v-if="choosing.tile.extras.length" class="mb-5">
                <legend class="label">Extras</legend>
                <div v-for="e in choosing.tile.extras" :key="e.id" class="flex min-h-12 items-center justify-between border-b border-line">
                    <span>{{ e.name }} <span class="text-soft">+{{ amount(e.price) }}</span></span>
                    <span class="flex items-center gap-1">
                        <button class="btn btn-small w-10 !px-0" :disabled="!choosing.extras[e.id]" :aria-label="`Less ${e.name}`" @click="choosing.extras[e.id]--"><Icon name="minus" /></button>
                        <span class="w-7 text-center font-bold">{{ choosing.extras[e.id] ?? 0 }}</span>
                        <button class="btn btn-small w-10 !px-0" :disabled="choosing.extras[e.id] >= 20" :aria-label="`More ${e.name}`" @click="choosing.extras[e.id] = (choosing.extras[e.id] ?? 0) + 1"><Icon name="plus" /></button>
                    </span>
                </div>
            </fieldset>
            <div class="flex items-center justify-between"><span class="font-semibold">Quantity</span><span class="flex items-center gap-1"><button class="btn w-11 !px-0" :disabled="choosing.quantity < 2" aria-label="Less" @click="choosing.quantity--"><Icon name="minus" /></button><span class="w-10 text-center text-lg font-bold">{{ choosing.quantity }}</span><button class="btn w-11 !px-0" aria-label="More" @click="choosing.quantity++"><Icon name="plus" /></button></span></div>
            <template #footer><button class="btn btn-main w-full justify-between" @click="addChosen"><span>Add to bill</span><span>{{ rs(chosenPrice) }}</span></button></template>
        </Modal>

        <Checkout v-if="paying" :lines="lines" @close="paying = false" @done="finished" @repriced="reprice" />

        <Modal v-if="result" :title="result.sale.change_due > 0 ? `Give change: ${rs(result.sale.change_due)}` : 'Sale complete'" @close="result = null">
            <p v-if="result.offline" class="mb-4 rounded-lg bg-mango-soft p-3">Saved on this device. It will be sent when the internet is back, and stock will update then.</p>
            <div v-if="result.warnings?.length" class="mb-4 rounded-lg bg-mango-soft p-3 text-sm"><p class="font-semibold">Stock on record is too low. Check these:</p><p v-for="w in result.warnings" :key="w">{{ w }}</p></div>
            <div class="torn mx-auto max-w-xs border-x border-t border-line bg-white p-4"><BillPaper :sale="result.sale" /></div>
            <template #footer><PrintButtons :sale="result.sale" class="w-full" /><button class="btn w-full" @click="result = null">New bill</button></template>
        </Modal>
    </div>
</template>
