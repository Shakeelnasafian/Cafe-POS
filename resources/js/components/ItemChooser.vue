<script setup>
import { computed, reactive, ref, watch } from 'vue';
import { amount, counted, rs } from '../lib/format';
import Icon from './Icon.vue';
import Modal from './Modal.vue';

/** Pick a size, extras and quantity, or the flavours inside a deal. Give `line` to change one that is already in the cart. Used by the till and the online shop. */
const props = defineProps({ item: { type: Object, required: true }, action: { type: String, default: 'Add to bill' }, max: { type: Number, default: 999 }, photo: Boolean, line: Object });
const emit = defineEmits(['close', 'add']);
const isDeal = props.item.type === 'deal';

const variant = ref(props.item.variants?.find((v) => v.id === props.line?.id) ?? props.item.variants?.[0]);
const quantity = ref(props.line?.quantity ?? 1);
const extras = reactive(Object.fromEntries((props.line?.extras ?? []).map((e) => [e.id, e.quantity])));
// A topping is priced by size, so changing the size swaps it for the same topping of the new size.
const offered = computed(() => (props.item.extras ?? []).filter((e) => !e.for_size || e.for_size === variant.value.name));
watch(variant, (size) => {
    for (const old of props.item.extras.filter((e) => extras[e.id] && e.for_size && e.for_size !== size.name)) {
        const same = props.item.extras.find((e) => e.name === old.name && e.for_size === size.name);
        if (same) extras[same.id] = extras[old.id];
        delete extras[old.id];
    }
});
const picked = computed(() => offered.value.filter((e) => extras[e.id]).map((e) => ({ ...e, quantity: extras[e.id] })));

// One question per piece: a deal with two pizzas asks twice.
const pieces = (props.item.choices ?? []).flatMap((c, slot) => Array.from({ length: c.quantity }, (_, n) => ({ slot, title: c.quantity > 1 ? `${c.label} ${n + 1} of ${c.quantity}` : c.label, options: c.options })));
const before = (props.line?.choices ?? []).map((ids) => [...ids]);
const chosen = ref(pieces.map((p) => p.options.find((o) => o.id === before[p.slot]?.[0] && before[p.slot].shift()) ?? (p.options.length === 1 ? p.options[0] : null)));
const unanswered = computed(() => chosen.value.filter((c) => !c).length);

const price = computed(() => (isDeal ? props.item.price : variant.value.price + picked.value.reduce((n, e) => n + e.price * e.quantity, 0)));

function dealContents() {
    let slot = 0;
    return props.item.contents.flatMap((c) => {
        if (!c.choice) return [{ name: c.name, quantity: c.quantity }];
        const mine = chosen.value.filter((_, i) => pieces[i].slot === slot);
        slot++;
        return mine.reduce((out, o) => {
            const same = out.find((x) => x.name === o.full_name);
            same ? same.quantity++ : out.push({ name: o.full_name, quantity: 1 });
            return out;
        }, []);
    });
}
function add() {
    const line = isDeal
        ? { type: 'deal', id: props.item.id, name: props.item.name, price: props.item.price, extras: [], contents: dealContents(), choices: props.item.choices.map((_, slot) => chosen.value.filter((_, i) => pieces[i].slot === slot).map((o) => o.id)) }
        : { type: 'product', id: variant.value.id, name: variant.value.name === 'Regular' ? props.item.name : `${props.item.name} (${variant.value.name})`, price: variant.value.price, extras: picked.value, contents: null };
    emit('add', line, quantity.value);
}
</script>
<template>
    <Modal :title="item.name" @close="emit('close')">
        <img v-if="photo && item.image" :src="item.image" alt="" class="-mx-5 -mt-5 mb-4 h-40 w-[calc(100%+2.5rem)] max-w-none object-cover sm:h-52" />
        <p v-if="isDeal" class="mb-4 text-soft">{{ item.contents.map(counted).join(', ') }}</p>
        <p v-else-if="item.description" class="mb-4 text-soft">{{ item.description }}</p>
        <fieldset v-for="(p, i) in pieces" :key="i" class="mb-5">
            <legend class="label">{{ p.title }}</legend>
            <div class="grid gap-2 sm:grid-cols-3" :class="p.options.length === 3 ? 'grid-cols-3' : 'grid-cols-2'"><button v-for="o in p.options" :key="o.id" type="button" class="choice px-2 py-2 leading-tight" :aria-pressed="chosen[i]?.id === o.id" @click="chosen[i] = o">{{ o.name.replace(/ Pizza$/, '') }}</button></div>
        </fieldset>
        <fieldset v-if="item.variants?.length > 1" class="mb-5">
            <legend class="label">Size</legend>
            <div class="grid grid-cols-2 gap-2 sm:grid-cols-3"><button v-for="v in item.variants" :key="v.id" type="button" class="choice py-2" :aria-pressed="variant.id === v.id" @click="variant = v">{{ v.name }}<span class="block text-sm font-normal">{{ rs(v.price) }}</span></button></div>
        </fieldset>
        <fieldset v-if="offered.length" class="mb-5">
            <legend class="label">Extras</legend>
            <div v-for="e in offered" :key="e.id" class="flex min-h-12 items-center justify-between border-b border-line">
                <span>{{ e.name }} <span class="text-soft">+{{ amount(e.price) }}</span></span>
                <span class="flex items-center gap-1">
                    <button type="button" class="btn btn-small w-11 !px-0" :disabled="!extras[e.id]" :aria-label="`Less ${e.name}`" @click="extras[e.id]--"><Icon name="minus" /></button>
                    <span class="w-7 text-center font-bold">{{ extras[e.id] ?? 0 }}</span>
                    <button type="button" class="btn btn-small w-11 !px-0" :disabled="extras[e.id] >= 20" :aria-label="`More ${e.name}`" @click="extras[e.id] = (extras[e.id] ?? 0) + 1"><Icon name="plus" /></button>
                </span>
            </div>
        </fieldset>
        <div class="flex items-center justify-between"><span class="font-semibold">Quantity</span><span class="flex items-center gap-1"><button type="button" class="btn w-11 !px-0" :disabled="quantity < 2" aria-label="Less" @click="quantity--"><Icon name="minus" /></button><span class="w-10 text-center text-lg font-bold">{{ quantity }}</span><button type="button" class="btn w-11 !px-0" :disabled="quantity >= max" aria-label="More" @click="quantity++"><Icon name="plus" /></button></span></div>
        <template #footer><button class="btn btn-main w-full justify-between" :disabled="unanswered > 0" @click="add"><span>{{ unanswered ? `Choose ${unanswered} more` : action }}</span><span>{{ rs(price * quantity) }}</span></button></template>
    </Modal>
</template>
