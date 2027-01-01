<script>
// Kept while the page is open, so going back to the cart does not ask again.
let located = null;
</script>
<script setup>
import { computed, nextTick, onMounted, reactive, ref, watch } from 'vue';
import Field from '../components/Field.vue';
import Icon from '../components/Icon.vue';
import { api } from '../lib/api';
import { itemsPayload, newUuid, totals, unitPrice } from '../lib/cart';
import { counted, rs } from '../lib/format';
import { explain, useAction, whereAmI } from '../lib/ui';
import { clock, extraText, telLink } from './menu';

const props = defineProps({ lines: Array, menu: Object, phones: Array });
const emit = defineEmits(['cart', 'placed', 'refresh']);

// Remembered on this phone only, so the next order is quicker.
const saved = (() => {
    try {
        return JSON.parse(localStorage.getItem('shop-details')) ?? {};
    } catch {
        return {};
    }
})();
const form = reactive({ type: 'delivery', customer_name: '', customer_phone: '', address: '', village: '', found_village: '', landmark: '', delivery_area_id: null, ...saved, note: '' });
// Saved while typing, so going back to the cart loses nothing.
watch(form, ({ note, ...details }) => localStorage.setItem('shop-details', JSON.stringify(details)));
// A village we found belongs to that location only, not to the next order or to an area from the list.
function forgetVillage() {
    if (form.village === form.found_village) form.village = '';
    form.found_village = '';
}
if (!(located?.until > Date.now())) forgetVillage();
const shop = computed(() => props.menu.shop);
// Sharing the location is the usual way; the list is for phones that cannot or people who prefer not to.
const place = ref(located?.until > Date.now() ? located.place : null);
const byList = ref(!shop.value.can_locate);
const canDeliver = computed(() => shop.value.can_locate || props.menu.areas.length > 0);
const area = computed(() => (byList.value ? props.menu.areas.find((a) => a.id === form.delivery_area_id) : place.value));
watch(() => props.menu.areas, (areas) => {
    if (!canDeliver.value) form.type = 'pickup';
    if (!areas.some((a) => a.id === form.delivery_area_id)) form.delivery_area_id = null;
}, { immediate: true });

const food = computed(() => totals(props.lines).total);
const chargeFor = (a) => (food.value >= shop.value.free_from ? a.charge : a.small_charge);
const delivery = computed(() => form.type === 'delivery');
const charge = computed(() => (delivery.value && area.value ? chargeFor(area.value) : 0));
// How much more food would make delivery free.
const short = computed(() => (charge.value && !area.value.charge ? shop.value.free_from - food.value : 0));
const areaOptions = computed(() => [{ id: null, name: 'Choose your area' }, ...props.menu.areas.map((a) => ({ id: a.id, name: `${a.name} (${chargeFor(a) ? rs(chargeFor(a)) : 'free delivery'})` }))]);
const minutes = computed(() => (delivery.value ? shop.value.delivery_minutes : shop.value.pickup_minutes));
const nightText = computed(() => {
    const s = shop.value;
    const day = s.free_km > 0 ? ` From ${clock(s.night_ends)} to ${clock(s.night_starts)} it is free within ${s.free_km} km${s.free_from ? ` when your food is ${rs(s.free_from)} or more` : ''}.` : '';
    return `Delivery is charged from ${clock(s.night_starts)} to ${clock(s.night_ends)}.${day}`;
});

// Say what is missing next to the box itself, once the customer has tried to order.
const tried = ref(false);
const missing = computed(() => ({
    customer_name: !form.customer_name.trim() && 'Enter your name.',
    // The server accepts the same ways of writing a number.
    customer_phone: !/^(0092|92|0)?3\d{9}$/.test(form.customer_phone.replace(/\D/g, '')) && 'Enter a mobile number, such as 0300 1234567.',
    area: delivery.value && !area.value && (byList.value ? 'Choose your area.' : finding.value ? 'Wait until we have your location, or choose your area from the list.' : 'Press "Use my location" so we can work out the delivery charge.'),
    address: delivery.value && !form.address.trim() && 'Enter your address so the rider can find you.',
}));
// The number is also checked on leaving its box, because the cafe calls it for every order.
const leftPhone = ref(false);
function cleanPhone(event) {
    const clean = event.target.value.replace(/[^\d\s()+-]/g, '');
    if (clean !== event.target.value) event.target.value = form.customer_phone = clean;
}
const error = (key) => ((tried.value || (key === 'customer_phone' && leftPhone.value && form.customer_phone)) && missing.value[key]) || undefined;

const { busy, run } = useAction();
defineExpose({ busy });

// Asked for as soon as delivery is chosen, so most customers only press Allow. Its own state, because
// waiting for the phone must not stop anyone from filling in the form or going back.
const finding = ref(false);
const trouble = ref('');
async function locate() {
    if (finding.value) return;
    finding.value = true;
    trouble.value = '';
    let at;
    try {
        at = await whereAmI();
    } catch (problem) {
        // The list still works when the phone cannot say where it is.
        trouble.value = props.menu.areas.length ? 'We could not get your location. Choose your area here, or allow location in the browser and try again.' : explain(problem);
        if (props.menu.areas.length) byList.value = true;
        finding.value = false;
        return;
    }
    try {
        place.value = { ...at, ...(await api.post('/shop/distance', at)) };
        located = { place: place.value, until: Date.now() + 10 * 60000 };
        nameVillage(at);
    } catch (problem) {
        place.value = null;
        trouble.value = explain(problem);
    } finally {
        finding.value = false;
    }
}
async function nameVillage(at) {
    const { name } = await api.post('/shop/place', at).catch(() => ({}));
    if (byList.value) return;
    forgetVillage();
    // Never replace what the customer typed.
    if (!name || form.village) return;
    form.village = form.found_village = name;
}
const askFirst = () => delivery.value && !byList.value && !place.value && locate();
onMounted(askFirst);
watch(delivery, askFirst);
function useList() {
    byList.value = true;
    trouble.value = '';
    forgetVillage();
}
function useLocation() {
    byList.value = false;
    trouble.value = '';
    askFirst();
}
let attempt = {};
const page = ref(null);
async function submit() {
    tried.value = true;
    if (Object.values(missing.value).some(Boolean)) {
        await nextTick();
        const first = page.value.querySelector('[aria-invalid=true], [data-missing]');
        first?.focus({ preventScroll: true });
        first?.scrollIntoView({ block: 'center' });
        return;
    }
    send();
}
// Nobody sees this box, so only a program fills it in.
const trap = ref('');
const send = () => run(async () => {
    const { landmark, village, found_village, ...rest } = form;
    const where = byList.value ? {} : { lat: place.value?.lat, lng: place.value?.lng, delivery_area_id: null };
    const street = form.address.trim();
    const address = [street, !street.toLowerCase().includes(village.trim().toLowerCase()) && village.trim(), landmark.trim() && `near ${landmark.trim().replace(/^near\s+/i, '')}`].filter(Boolean).join(', ');
    const body = { ...rest, website: trap.value, address, ...(delivery.value && where), expected_total: food.value + charge.value, items: itemsPayload(props.lines) };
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
const label = computed(() => (busy.value ? 'Please wait' : 'Place order'));
</script>
<template>
    <main ref="page" class="mx-auto max-w-6xl px-4 pt-4">
        <button class="btn btn-quiet -ml-2 !px-2" :disabled="busy" @click="emit('cart')"><Icon name="back" />Back to cart</button>
        <h2 class="mt-1 text-3xl leading-tight">Checkout</h2>
        <form id="order" novalidate class="mt-4 items-start gap-10 lg:grid lg:grid-cols-[1fr_22rem]" @submit.prevent="submit">
            <div class="space-y-8">
                <section>
                    <h3 class="sign text-xl font-bold">How do you want your food?</h3>
                    <div v-if="canDeliver" class="mt-2 grid grid-cols-2 gap-3"><button v-for="[key, icon, name, about] in [['delivery', 'truck', 'Delivery', 'We bring it to you'], ['pickup', 'box', 'Pickup', 'Collect it at the cafe']]" :key="key" type="button" class="choice flex min-h-18 flex-col items-start gap-1 rounded-xl p-3 text-left sm:flex-row sm:items-center sm:gap-3 sm:px-4" :aria-pressed="form.type === key" @click="form.type = key"><Icon :name="icon" /><span class="leading-tight">{{ name }}<span class="block text-sm font-normal">{{ about }}</span></span></button></div>
                    <p v-if="!delivery" class="mt-3 rounded-lg bg-mango-soft p-3">{{ canDeliver ? 'Pick up' : 'Pickup only for now,' }} from {{ shop.address }}. <a class="font-semibold underline" :href="shop.map" target="_blank" rel="noopener">Open in Google Maps</a></p>
                    <p v-if="minutes" class="mt-3 flex items-center gap-2 font-semibold"><Icon name="clock" />{{ delivery ? `Delivery in about ${minutes} minutes` : `Ready in about ${minutes} minutes` }}</p>
                </section>
                <section>
                    <h3 class="sign text-xl font-bold">Your details</h3>
                    <div class="mt-2 grid gap-4 sm:grid-cols-2">
                        <Field v-model="form.customer_name" label="Name" maxlength="100" autocomplete="name" required :error="error('customer_name')" />
                        <Field v-model="form.customer_phone" @input="cleanPhone" @blur="leftPhone = true" label="Mobile number" type="tel" maxlength="20" autocomplete="tel" placeholder="0300 1234567" required hint="We call this number to confirm your order" :error="error('customer_phone')" />
                    </div>
                </section>
                <section v-if="delivery">
                    <h3 class="sign text-xl font-bold">Delivery address</h3>
                    <div class="mt-2 space-y-4">
                        <div v-if="!byList">
                            <div v-if="place" class="flex items-center justify-between gap-3 rounded-lg bg-mango-soft p-3"><span class="flex items-center gap-3"><Icon name="pin" /><span><strong>{{ place.km }} km from the cafe</strong><span class="block text-sm">Delivery {{ charge ? rs(charge) : 'is free' }}</span></span></span><button type="button" class="btn btn-small" :disabled="busy || finding" @click="locate">{{ finding ? 'Finding you' : 'Update' }}</button></div>
                            <p v-else-if="finding" class="flex min-h-14 items-center gap-3 rounded-lg bg-mango-soft p-3" role="status" :data-missing="error('area')" tabindex="-1"><Icon name="pin" /><span><strong>Finding you</strong><span class="block text-sm">If your phone asks, press Allow. We then work out the delivery charge.</span></span></p>
                            <button v-else type="button" class="btn min-h-14 w-full !border-mango !bg-mango text-lg" :data-missing="error('area')" :disabled="busy" @click="locate"><Icon name="pin" />Use my location</button>
                            <p v-if="trouble" class="mt-2 font-semibold text-chilli" role="alert">{{ trouble }}</p>
                            <p v-if="error('area') && !trouble" class="mt-1 text-sm font-semibold text-chilli">{{ error('area') }}</p>
                            <p class="mt-1 text-sm text-soft">For an order to another place, choose the area from the list. We use your location only for the charge and to guide the rider. A rounded position goes to OpenStreetMap to find the village name.</p>
                            <button v-if="menu.areas.length" type="button" class="min-h-11 font-semibold underline" @click="useList">Choose my area from a list instead</button>
                        </div>
                        <div v-else>
                            <p v-if="trouble" class="mb-3 rounded-lg bg-mango-soft p-3" role="alert">{{ trouble }}</p>
                            <Field v-model="form.delivery_area_id" label="Area" :options="areaOptions" required :error="error('area')" />
                            <p v-if="phones.length" class="mt-1 text-sm text-soft">Is your area not in the list? Call us: <template v-for="(p, i) in phones" :key="p">{{ i ? ' or ' : '' }}<a class="font-semibold whitespace-nowrap underline" :href="telLink(p)">{{ p }}</a></template>.</p>
                            <button v-if="shop.can_locate" type="button" class="min-h-11 font-semibold underline" @click="useLocation">Use my location instead</button>
                        </div>
                        <Field v-model="form.address" type="textarea" label="House and street" maxlength="230" autocomplete="street-address" placeholder="House number, street or mohalla" required :error="error('address')" />
                        <div>
                            <Field v-model="form.village" label="Village or town" maxlength="80" />
                            <p v-if="form.village && form.village === form.found_village" class="mt-1 text-sm text-soft">Found from your location. Change it if it is wrong. Map data © <a class="underline" href="https://www.openstreetmap.org/copyright" target="_blank" rel="noopener">OpenStreetMap contributors</a></p>
                        </div>
                        <Field v-model="form.landmark" label="Nearest landmark (optional)" maxlength="100" placeholder="Near the mosque, school or shop" />
                    </div>
                </section>
                <div class="absolute -left-[999rem]" aria-hidden="true"><label>Website <input v-model="trap" type="text" name="website" tabindex="-1" autocomplete="off" /></label></div>
                <section>
                    <h3 class="sign text-xl font-bold">Anything else?</h3>
                    <Field v-model="form.note" class="mt-2" label="Note for the kitchen (optional)" maxlength="255" placeholder="Less spicy" />
                </section>
            </div>
            <aside class="slip torn mt-8 lg:sticky lg:top-4 lg:mt-0" aria-label="Your order">
                <h3 class="sign text-xl font-bold">Your order</h3>
                <ul class="mt-1"><li v-for="l in lines" :key="l.key" class="flex justify-between gap-3 py-1"><span>{{ l.quantity }}x {{ l.name }}<span v-if="l.contents || l.extras.length" class="block text-sm text-soft">{{ l.contents ? l.contents.map(counted).join(', ') : l.extras.map(extraText).join(', ') }}</span></span><span class="whitespace-nowrap">{{ rs(unitPrice(l) * l.quantity) }}</span></li></ul>
                <dl class="mt-2 border-t border-dashed border-ink/30 pt-3">
                    <div class="flex justify-between"><dt>Food</dt><dd>{{ rs(food) }}</dd></div>
                    <div v-if="delivery" class="flex justify-between"><dt>Delivery</dt><dd>{{ !area ? (byList ? 'Choose your area' : finding ? 'Finding you' : 'Needs your location') : charge ? rs(charge) : 'Free' }}</dd></div>
                    <div class="mt-1 flex justify-between gap-3 text-2xl leading-tight font-bold"><dt :class="delivery && !area && 'text-lg leading-tight'">{{ delivery && !area ? 'Total before delivery' : 'Total' }}</dt><dd class="whitespace-nowrap">{{ rs(food + charge) }}</dd></div>
                </dl>
                <p v-if="short" class="mt-3 font-semibold">Add {{ rs(short) }} more food and delivery is free.</p>
                <p v-else-if="delivery && shop.night" class="mt-3 text-sm">{{ nightText }}</p>
                <p class="mt-3 flex items-center gap-2 font-semibold"><Icon name="cash" />{{ delivery ? 'Pay in cash when it arrives' : 'Pay in cash when you pick it up' }}</p>
                <p v-if="!shop.open" class="mt-3 font-semibold text-chilli">We are not taking online orders right now.</p>
                <button class="btn btn-main mt-4 hidden min-h-14 w-full text-lg lg:flex" :disabled="busy || !shop.open">{{ label }}</button>
            </aside>
        </form>
        <div class="fixed inset-x-0 bottom-0 z-30 border-t border-line bg-white p-3 pb-[calc(0.75rem+env(safe-area-inset-bottom))] lg:hidden"><p class="mb-2 flex justify-between gap-3 text-sm"><span>Food {{ rs(food) }}</span><span v-if="delivery">{{ area ? `Delivery ${charge ? rs(charge) : 'free'}` : 'Delivery not added yet' }}</span></p><button form="order" class="btn btn-main min-h-14 w-full justify-between px-5 text-lg" :disabled="busy || !shop.open"><span>{{ label }}</span><span>{{ rs(food + charge) }}</span></button></div>
    </main>
</template>
