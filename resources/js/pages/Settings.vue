<script setup>
import { reactive, ref } from 'vue';
import Field from '../components/Field.vue';
import Modal from '../components/Modal.vue';
import PageHead from '../components/PageHead.vue';
import { api } from '../lib/api';
import { rs } from '../lib/format';
import { useAction, useLoad, whereAmI } from '../lib/ui';
import { useAuth } from '../stores/auth';
import { useCatalog } from '../stores/catalog';

const auth = useAuth();
const form = reactive({});
const alerts = ref({});
const show = ({ data, alerts: state }) => {
    alerts.value = state;
    return Object.assign(form, data, { brevo_key: '' });
};
const page = useLoad(async () => show(await api.get('/settings')));
const { busy, run } = useAction();
const save = () => run(async () => {
    show(await api.put('/settings', { ...form, delivery_minutes: form.delivery_minutes || null, pickup_minutes: form.pickup_minutes || null }));
    await useCatalog().refresh();
}, 'Settings saved');
const testAlert = () => run(() => api.post('/settings/test-alert'), 'Test email sent. Look in your inbox, and in spam too.');
const areas = useLoad(() => (auth.can('areas.manage') ? api.get('/delivery-areas') : { data: [] }));
const area = ref(null);
const saveArea = () => run(async () => {
    await (area.value.id ? api.put(`/delivery-areas/${area.value.id}`, area.value) : api.post('/delivery-areas', area.value));
    area.value = null;
    areas.reload();
}, 'Area saved');
const removeArea = () => run(async () => {
    await api.delete(`/delivery-areas/${area.value.id}`);
    area.value = null;
    areas.reload();
}, 'Area deleted');
const locateCafe = () => run(async () => {
    const at = await whereAmI();
    form.shop_location = `${at.lat}, ${at.lng}`;
}, 'Location found. Press Save settings to keep it.');
const hours = Object.fromEntries(Array.from({ length: 13 }, (_, h) => [h, h === 0 ? 'Midnight' : h === 12 ? 'Noon' : `${h} am`]));
</script>
<template>
    <div class="max-w-2xl p-4 lg:p-6">
        <PageHead title="Settings" />
        <p v-if="page.error" class="panel p-6">{{ page.error }}</p>
        <form v-else-if="page.data" class="panel space-y-4 p-5" @submit.prevent="save">
            <h2>On the bill</h2>
            <Field v-model="form.business_name" label="Business name" maxlength="100" required />
            <Field v-model="form.business_address" label="Address" maxlength="255" />
            <div class="grid gap-4 sm:grid-cols-2"><Field v-model="form.business_phone" label="Phone" maxlength="50" /><Field v-model="form.invoice_prefix" label="Bill numbers start with" maxlength="10" pattern="[A-Za-z0-9\-]+" required /></div>
            <Field v-model="form.bill_footer" label="Message at the bottom" maxlength="255" />
            <Field v-model="form.paper_size" label="Usual paper size" :options="{ '58mm': '58 mm portable', '80mm': '80 mm', a6: 'A6', a5: 'A5', a4: 'A4 portable' }" hint="Each device can pick a different size when printing" />
            <h2 class="border-t border-line pt-4">Rules</h2>
            <Field v-model="form.day_starts_at" label="A new business day starts at" :options="hours" hint="Sales before this time count towards the day before" />
            <Field v-model="form.block_short_stock" type="checkbox" label="Stop a sale when stock on record is too low" :disabled="!auth.can('users.manage')" />
            <h2 class="border-t border-line pt-4">Online orders</h2>
            <p class="text-soft">Turn online orders on or off from the Orders page.</p>
            <div class="grid grid-cols-2 gap-4"><Field v-model="form.online_opens" label="Open from" type="time" required /><Field v-model="form.online_closes" label="Until" type="time" required /></div>
            <div class="grid grid-cols-2 gap-4"><Field v-model="form.delivery_minutes" label="Delivery takes about (minutes)" type="number" min="5" max="240" /><Field v-model="form.pickup_minutes" label="Pickup is ready in about (minutes)" type="number" min="5" max="240" /></div>
            <p class="!mt-1 text-sm text-soft">Customers see these times. Leave them empty to show none.</p>
            <Field v-model="form.online_max_total" label="Largest online order (Rs of food)" type="number" min="1000" step="1" required hint="For a larger order customers are asked to call. This limits what a fake order can cost." />
            <h2 class="border-t border-line pt-4">WhatsApp and email</h2>
            <Field v-model="form.whatsapp_number" label="WhatsApp number for orders" type="tel" maxlength="20" placeholder="0300 1234567" hint="Customers get a button that sends their order to this number. Leave empty to hide the button." />
            <Field v-model="form.alert_email" label="Email new orders to" type="email" maxlength="150" hint="Leave empty to stop the emails." />
            <template v-if="auth.can('users.manage')">
                <Field v-model="form.brevo_key" label="Brevo API key" type="password" maxlength="255" autocomplete="new-password" :placeholder="alerts.has_key ? 'Saved. Paste a new key to replace it.' : ''" hint="From Brevo: Settings, then SMTP & API, then API keys. It is stored encrypted and never shown again." />
                <Field v-model="form.alert_from" label="Emails come from" type="email" maxlength="150" :placeholder="alerts.sender" hint="Brevo must have this address or its domain verified." />
            </template>
            <p v-if="alerts.problem" class="rounded-lg bg-chilli-soft p-3" role="alert"><strong>The last order email was not sent.</strong> {{ alerts.problem }}</p>
            <div v-if="alerts.has_key"><button type="button" class="btn btn-small" :disabled="busy" @click="testAlert">Send a test email</button><p class="mt-1 text-sm text-soft">Save your changes first.</p></div>
            <h2 class="border-t border-line pt-4">Delivery charges</h2>
            <div>
                <Field v-model="form.shop_location" label="Where the cafe is" placeholder="34.012345, 71.123456" hint="Stand in the cafe with your phone and press the button, or copy the two numbers from Google Maps. Until this is set, customers choose from the areas below." />
                <button type="button" class="btn btn-small mt-2" :disabled="busy" @click="locateCafe">Use this device's location</button>
            </div>
            <Field v-model="form.find_place_names" type="checkbox" label="Fill in the customer's village from OpenStreetMap" />
            <div class="grid grid-cols-2 gap-4"><Field v-model="form.delivery_per_km" label="Charge per km (Rs)" type="number" min="0" required /><Field v-model="form.free_delivery_km" label="Free within (km)" type="number" min="0" required /><Field v-model="form.delivery_max_km" label="Farthest delivery (km)" type="number" min="0.1" required /><Field v-model="form.delivery_road_extra" label="Extra for roads (%)" type="number" min="0" max="100" required hint="Roads are longer than a straight line" /><Field v-model="form.night_starts" label="Free delivery stops at" type="time" required /><Field v-model="form.night_ends" label="And starts again at" type="time" required /></div>
            <Field v-model="form.free_delivery_from" label="Free delivery needs an order of (Rs)" type="number" min="0" required hint="Smaller orders are still taken, and pay the charge per km." />
            <button class="btn btn-main" :disabled="busy">Save settings</button>
        </form>
        <section v-if="page.data && auth.can('areas.manage')" class="panel mt-5 p-5">
            <div class="mb-2 flex items-center justify-between gap-3"><h2>Delivery areas</h2><button class="btn btn-small" @click="area = { name: '', km: null, is_active: true }">Add area</button></div>
            <p class="mb-3 text-soft">For customers who do not share their location. The charge is worked out from the distance.</p>
            <p v-if="!areas.data?.data.length" class="py-4 text-soft">No areas yet, so customers can only order for pickup.</p>
            <ul class="divide-y divide-line"><li v-for="a in areas.data?.data" :key="a.id" class="flex items-center justify-between gap-3 py-2"><span><strong>{{ a.name }}</strong><span v-if="!a.is_active" class="tag ml-2 bg-mango-soft">Off</span><span class="block text-sm text-soft">{{ a.km }} km, {{ rs(Math.round(a.km * form.delivery_per_km)) }}{{ a.km <= form.free_delivery_km ? ' or free' : '' }}</span></span><button class="btn btn-small" @click="area = { ...a }">Edit</button></li></ul>
        </section>
        <Modal v-if="area" :title="area.id ? area.name : 'Add area'" @close="area = null">
            <form id="area" class="space-y-4" @submit.prevent="saveArea">
                <Field v-model="area.name" label="Name customers will recognise" maxlength="100" required />
                <Field v-model="area.km" label="Distance from the cafe (km)" type="number" min="0.1" required />
                <Field v-model="area.is_active" type="checkbox" label="Deliver here now" />
            </form>
            <template #footer><button v-if="area.id" class="btn mr-auto text-chilli" :disabled="busy" @click="removeArea">Delete</button><button form="area" class="btn btn-main" :disabled="busy">Save area</button></template>
        </Modal>
    </div>
</template>
