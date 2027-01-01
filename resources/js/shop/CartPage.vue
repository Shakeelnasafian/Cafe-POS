<script setup>
import { computed, nextTick, onUnmounted, ref } from 'vue';
import Icon from '../components/Icon.vue';
import { changeLine, totals, unitPrice } from '../lib/cart';
import { counted, rs } from '../lib/format';
import { extraText, itemOf, photosOf } from './menu';

const props = defineProps({ lines: Array, menu: Object });
const emit = defineEmits(['menu', 'checkout', 'edit']);
const rows = computed(() => props.lines.map((line) => ({ line, photo: photosOf(itemOf(line, props.menu) ?? {})[0] })));
// Only items with a size, an extra or a flavour have something to change.
const canEdit = (line) => {
    const item = itemOf(line, props.menu);
    return item && (item.choices?.length || item.extras?.length || item.variants?.length > 1);
};
const food = computed(() => totals(props.lines).total);
const count = computed(() => props.lines.reduce((n, l) => n + l.quantity, 0));
const open = computed(() => props.menu.shop.open);
const tooMuch = computed(() => food.value > props.menu.shop.max_total);

// A removed item can be put back for a few seconds. The focus goes to Undo, so a second tap does not remove the next item.
const removed = ref(null);
const undoButton = ref(null);
let timer;
async function remove(line) {
    removed.value = { line, at: props.lines.indexOf(line) };
    props.lines.splice(removed.value.at, 1);
    clearTimeout(timer);
    timer = setTimeout(() => (removed.value = null), 8000);
    await nextTick();
    undoButton.value?.focus();
}
function undo() {
    clearTimeout(timer);
    props.lines.splice(removed.value.at, 0, removed.value.line);
    removed.value = null;
}
onUnmounted(() => clearTimeout(timer));
</script>
<template>
    <main class="mx-auto max-w-6xl px-4 pt-6">
        <div v-if="removed" class="mb-4 flex items-center justify-between gap-3 rounded-lg bg-leaf-deep py-1 pr-1 pl-4 text-white" role="status"><span>{{ removed.line.name }} removed</span><button ref="undoButton" class="min-h-11 px-4 font-bold text-mango underline" @click="undo">Undo</button></div>
        <div v-if="!lines.length" class="mx-auto max-w-sm py-12 text-center">
            <span class="mx-auto grid size-20 place-items-center rounded-full bg-mango"><Icon name="sell" class="!size-10" /></span>
            <h2 class="mt-4 text-3xl">Your cart is empty</h2>
            <p class="mt-1 text-soft">Choose something from the menu and it will show here.</p>
            <button class="btn btn-main mt-5 min-h-12 w-full text-lg" @click="emit('menu')">See the menu</button>
        </div>
        <template v-else>
            <h2 class="text-3xl leading-tight">Your cart</h2>
            <div class="mt-3 items-start gap-10 lg:grid lg:grid-cols-[1fr_22rem]">
                <div>
                    <ul class="border-t border-line">
                        <li v-for="{ line: l, photo } in rows" :key="l.key" class="flex gap-3 border-b border-line py-4 sm:gap-4">
                            <img v-if="photo" :src="photo" alt="" class="size-20 shrink-0 rounded-xl object-cover sm:size-24" />
                            <div class="flex min-w-0 flex-1 flex-col">
                                <div class="flex justify-between gap-3 text-lg leading-tight font-bold"><span>{{ l.name }}</span><span class="whitespace-nowrap">{{ rs(unitPrice(l) * l.quantity) }}</span></div>
                                <p v-if="l.contents" class="mt-1 text-sm text-soft">{{ l.contents.map(counted).join(', ') }}</p>
                                <p v-if="l.extras.length" class="mt-1 text-sm text-soft">{{ l.extras.map(extraText).join(', ') }}</p>
                                <p v-if="l.quantity > 1" class="mt-1 text-sm text-soft">{{ rs(unitPrice(l)) }} each</p>
                                <div class="mt-auto flex flex-wrap items-center justify-between pt-2">
                                    <div class="flex items-center rounded-lg border border-line"><button class="btn btn-quiet w-11 !px-0" :disabled="l.quantity < 2" :aria-label="`One less ${l.name}`" @click="changeLine(lines, l, -1)"><Icon name="minus" /></button><span class="w-8 text-center text-lg font-bold">{{ l.quantity }}</span><button class="btn btn-quiet w-11 !px-0" :disabled="l.quantity >= menu.shop.max_each" :aria-label="`One more ${l.name}`" @click="changeLine(lines, l, 1)"><Icon name="plus" /></button></div>
                                    <span class="-ml-2 flex sm:ml-0"><button v-if="canEdit(l)" class="btn btn-quiet !px-2 text-sm" :aria-label="`Change ${l.name}`" @click="emit('edit', l)">Change</button><button class="btn btn-quiet !px-2 text-sm text-chilli" :aria-label="`Remove ${l.name}`" @click="remove(l)"><Icon name="bin" />Remove</button></span>
                                </div>
                            </div>
                        </li>
                    </ul>
                    <button class="btn mt-4" @click="emit('menu')"><Icon name="plus" />Add more items</button>
                </div>
                <aside class="slip torn mt-6 lg:sticky lg:top-20 lg:mt-0" aria-label="Total">
                    <dl>
                        <div class="flex justify-between"><dt>{{ count }} {{ count === 1 ? 'item' : 'items' }}</dt><dd>{{ rs(food) }}</dd></div>
                        <div class="flex justify-between"><dt>Delivery</dt><dd>Added at checkout</dd></div>
                        <div class="mt-3 flex justify-between border-t border-dashed border-ink/30 pt-3 text-2xl font-bold"><dt>Food total</dt><dd>{{ rs(food) }}</dd></div>
                    </dl>
                    <p v-if="tooMuch" class="mt-3 font-semibold text-chilli" role="status">Online orders go up to {{ rs(menu.shop.max_total) }} of food. Please call us for a larger order.</p>
                    <p v-if="!open" class="mt-3 font-semibold text-chilli">We are not taking online orders right now.</p>
                    <button class="btn btn-main mt-4 hidden min-h-14 w-full text-lg lg:flex" :disabled="!open || tooMuch" @click="emit('checkout')">Go to checkout</button>
                    <p class="mt-3 text-sm">Pay in cash when you get your food.</p>
                </aside>
            </div>
            <div class="fixed inset-x-0 bottom-0 z-30 border-t border-line bg-white p-3 pb-[calc(0.75rem+env(safe-area-inset-bottom))] lg:hidden"><button class="btn btn-main min-h-14 w-full justify-between px-5 text-lg" :disabled="!open || tooMuch" @click="emit('checkout')"><span>Go to checkout</span><span>{{ rs(food) }}</span></button></div>
        </template>
    </main>
</template>
