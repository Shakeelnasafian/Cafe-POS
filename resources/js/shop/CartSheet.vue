<script setup>
import { computed, reactive, ref, watch } from 'vue';
import Field from '../components/Field.vue';
import Icon from '../components/Icon.vue';
import Modal from '../components/Modal.vue';
import { api } from '../lib/api';
import { changeLine, itemsPayload, newUuid, totals, unitPrice } from '../lib/cart';
import { amount, rs } from '../lib/format';
import { useAction, whereAmI } from '../lib/ui';

const props = defineProps({ lines: Array, menu: Object });
const emit = defineEmits(['close', 'placed', 'refresh']);

const step = ref('cart');
// Remembered on this phone only, so the next order is quicker.
const saved = (() => {
    try {
        return JSON.parse(localStorage.getItem('shop-details')) ?? {};
    } catch {
        return {};
    }
})();
const form = reactive({ type: 'delivery', customer_name: '', customer_phone: '', address: '', delivery_area_id: null, ...saved, note: '' });
const shop = computed(() => props.menu.shop);
// Sharing the location is the usual way; the list is for phones that cannot or people who prefer not to.
const place = ref(null);
const byList = ref(!shop.value.can_locate);
const canDeliver = computed(() => shop.value.can_locate || props.menu.areas.length > 0);
const area = computed(() => (byList.value ? props.menu.areas.find((a) => a.id === form.delivery_area_id) : place.value));
watch(() => props.menu.areas, (areas) => {
    if (!canDeliver.value) form.type = 'pickup';
    if (!areas.some((a) => a.id === form.delivery_area_id)) form.delivery_area_id = null;
}, { immediate: true });

const food = computed(() => totals(props.lines).total);
const chargeFor = (a) => (food.value >= shop.value.free_from ? a.charge : a.small_charge);
const charge = computed(() => (form.type === 'delivery' && area.value ? chargeFor(area.value) : 0));
// How much more food would make delivery free.
const short = computed(() => (charge.value && !area.value.charge ? shop.value.free_from - food.value : 0));
const areaOptions = computed(() => props.menu.areas.map((a) => ({ id: a.id, name: `${a.name} (${chargeFor(a) ? rs(chargeFor(a)) : 'free delivery'})` })));

const { busy, run } = useAction();
defineExpose({ busy });
const locate = () => run(async () => {
    const at = await whereAmI();
    place.value = { ...at, ...(await api.post('/shop/distance', at)) };
});
let attempt = {};
const send = () => run(async () => {
    const { note, ...details } = form;
    localStorage.setItem('shop-details', JSON.stringify(details));
    const where = byList.value ? {} : { lat: place.value.lat, lng: place.value.lng, delivery_area_id: null };
    const body = { ...form, ...(form.type === 'delivery' && where), expected_total: food.value + charge.value, items: itemsPayload(props.lines) };
    // Pressing the button again after a lost connection must not order twice, so the same order keeps its id.
    const same = JSON.stringify(body);
    if (attempt.same !== same) attempt = { same, uuid: newUuid() };
    try {
        emit('placed', (await api.post('/shop/orders', { ...body, uuid: attempt.uuid })).data);
    } catch (error) {
        if (error.status === 409 || error.status === 422) {
            emit('refresh');
            if (place.value) place.value = { ...place.value, ...(await api.post('/shop/distance', { lat: place.value.lat, lng: place.value.lng }).catch(() => ({}))) };
        }
        throw error;
    }
});
</script>
<template>
    <Modal :title="step === 'cart' ? 'Your cart' : 'Where should it go?'" @close="busy || emit('close')">
        <template v-if="step === 'cart'">
            <p v-if="!lines.length" class="py-8 text-center text-soft">Your cart is empty. Tap an item on the menu to add it.</p>
            <ul class="divide-y divide-line">
                <li v-for="l in lines" :key="l.key" class="py-3">
                    <div class="flex justify-between gap-3 font-semibold"><span>{{ l.name }}</span><span>{{ amount(unitPrice(l) * l.quantity) }}</span></div>
                    <p v-if="l.contents" class="text-sm text-soft">{{ l.contents.map((c) => `${c.quantity} ${c.name}`).join(', ') }}</p>
                    <p v-for="e in l.extras" :key="e.id" class="text-sm text-soft">+ {{ e.quantity > 1 ? `${e.quantity} x ` : '' }}{{ e.name }}</p>
                    <div class="mt-2 flex items-center gap-1"><button class="btn w-11 !px-0" :aria-label="`One less ${l.name}`" @click="changeLine(lines, l, -1)"><Icon name="minus" /></button><span class="w-10 text-center text-lg font-bold">{{ l.quantity }}</span><button class="btn w-11 !px-0" :disabled="l.quantity >= 50" :aria-label="`One more ${l.name}`" @click="changeLine(lines, l, 1)"><Icon name="plus" /></button></div>
                </li>
            </ul>
        </template>
        <form v-else id="order" class="space-y-4" @submit.prevent="send">
            <div v-if="canDeliver" class="grid grid-cols-2 gap-2"><button v-for="(name, key) in { delivery: 'Deliver to me', pickup: 'I will pick it up' }" :key="key" type="button" class="choice" :aria-pressed="form.type === key" @click="form.type = key">{{ name }}</button></div>
            <p v-else class="rounded-lg bg-mango-soft p-3">Pickup only for now, from {{ shop.address }}.</p>
            <Field v-model="form.customer_name" label="Name" maxlength="100" autocomplete="name" required />
            <Field v-model="form.customer_phone" label="Mobile number" type="tel" maxlength="20" autocomplete="tel" placeholder="0300 1234567" required hint="We call this number to confirm your order" />
            <template v-if="form.type === 'delivery'">
                <div v-if="!byList">
                    <p class="label">Where are you?</p>
                    <div v-if="place" class="flex items-center justify-between gap-3 rounded-lg bg-mango-soft p-3"><span><strong>{{ place.km }} km from the cafe</strong><span class="block text-sm">Delivery {{ charge ? rs(charge) : 'is free' }}</span></span><button type="button" class="btn btn-small" :disabled="busy" @click="locate">Update</button></div>
                    <button v-else type="button" class="btn min-h-14 w-full !border-mango !bg-mango text-lg" :disabled="busy" @click="locate">{{ busy ? 'Finding you' : 'Use my location' }}</button>
                    <p class="mt-1 text-sm text-soft">Press this at the delivery address. We use it only for the charge and to guide the rider.</p>
                    <button v-if="menu.areas.length" type="button" class="min-h-11 font-semibold underline" @click="byList = true">Choose my area from a list instead</button>
                </div>
                <div v-else>
                    <Field v-model="form.delivery_area_id" label="Area" :options="areaOptions" required />
                    <button v-if="shop.can_locate" type="button" class="min-h-11 font-semibold underline" @click="byList = false">Use my location instead</button>
                </div>
                <p v-if="shop.night" class="text-sm text-soft">Free delivery is only in the daytime.</p>
                <Field v-model="form.address" label="Address and nearest landmark" maxlength="400" autocomplete="street-address" placeholder="House, street, near the mosque" required />
            </template>
            <Field v-model="form.note" label="Note (optional)" maxlength="255" placeholder="Less spicy" />
            <dl class="border-t border-dashed border-line pt-3">
                <div class="flex justify-between"><dt>Food</dt><dd>{{ rs(food) }}</dd></div>
                <div v-if="form.type === 'delivery'" class="flex justify-between"><dt>Delivery</dt><dd>{{ !area ? (byList ? 'Choose your area' : 'Needs your location') : charge ? rs(charge) : 'Free' }}</dd></div>
                <div class="flex justify-between text-2xl font-bold"><dt>Total</dt><dd>{{ rs(food + charge) }}</dd></div>
            </dl>
            <p class="font-semibold">{{ form.type === 'delivery' ? 'Pay in cash when it arrives.' : 'Pay in cash when you pick it up.' }}</p>
            <p v-if="short" class="rounded-lg bg-mango-soft p-3">Add {{ rs(short) }} more food and delivery is free.</p>
        </form>
        <template #footer>
            <p v-if="!shop.open" class="w-full px-1 font-semibold text-chilli">We are not taking online orders right now.</p>
            <button v-if="step === 'cart'" class="btn btn-main min-h-14 w-full justify-between text-lg" :disabled="!lines.length || !shop.open" @click="step = 'details'"><span>Continue</span><span>{{ rs(food) }}</span></button>
            <template v-else><button class="btn min-h-14" @click="step = 'cart'">Back</button><button form="order" class="btn btn-main min-h-14 flex-1 text-lg" :disabled="busy || !shop.open || !lines.length || (form.type === 'delivery' && !area)">{{ busy ? 'Sending' : 'Place order' }}</button></template>
        </template>
    </Modal>
</template>
