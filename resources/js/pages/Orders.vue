<script setup>
import { onUnmounted, ref, watch } from 'vue';
import BillPaper from '../components/BillPaper.vue';
import Field from '../components/Field.vue';
import Modal from '../components/Modal.vue';
import PageHead from '../components/PageHead.vue';
import Pager from '../components/Pager.vue';
import PrintButtons from '../components/PrintButtons.vue';
import { api } from '../lib/api';
import { amount, dateTime, rs } from '../lib/format';
import { useAction, useLoad } from '../lib/ui';
import { useAuth } from '../stores/auth';
import { useOrders } from '../stores/orders';

const auth = useAuth();
const orders = useOrders();
const past = ref(false);
const page = ref(1);
const list = useLoad(() => api.get('/orders', { past: past.value, page: page.value }));
watch(past, () => (page.value === 1 ? list.reload() : (page.value = 1)));
watch(page, list.reload);
watch(() => orders.waiting, list.reload);
const timer = setInterval(() => past.value || list.reload(), 30000);
onUnmounted(() => clearInterval(timer));

const { busy, run } = useAction();
const bill = ref(null);
const rejecting = ref(null);
const showBill = async (order) => (bill.value = (await api.get(`/sales/${order.sale_id}`)).data);
const refresh = () => {
    list.reload();
    orders.check();
};
const act = (order, step, body, done) => run(async () => {
    try {
        const { data } = await api.post(`/orders/${order.id}/${step}`, body);
        rejecting.value = null;
        if (step === 'accept') await showBill(data);
    } finally {
        refresh();
    }
}, done);
const taking = (enabled) => run(async () => Object.assign(orders, await api.put('/orders/taking', { enabled })), enabled ? 'Online orders are on' : 'Online orders are paused');

const STATES = { new: 'New', accepted: 'Being prepared', on_the_way: 'On the way', ready: 'Ready for pickup', completed: 'Completed', rejected: 'Rejected', cancelled: 'Cancelled' };
const nextStep = (o) => ({ accepted: o.type === 'delivery' ? 'Sent with rider' : 'Ready for pickup', on_the_way: `Delivered, ${rs(o.total)} received`, ready: `Picked up, ${rs(o.total)} received` })[o.status];
const whatsapp = (phone) => `https://wa.me/92${phone.slice(1)}`;
</script>
<template>
    <div class="p-4 lg:p-6">
        <PageHead title="Online orders">
            <span v-if="orders.enabled !== null" class="tag !text-sm" :class="orders.enabled ? 'bg-leaf-soft text-leaf' : 'bg-chilli-soft text-chilli'">{{ orders.enabled ? 'Taking orders' : 'Not taking orders' }}</span>
            <button v-if="auth.can('orders.manage') && orders.enabled !== null" class="btn" :disabled="busy" @click="taking(!orders.enabled)">{{ orders.enabled ? 'Pause online orders' : 'Start taking orders' }}</button>
        </PageHead>
        <div class="mb-4 flex gap-2"><button class="choice" :aria-pressed="!past" @click="past = false">Current</button><button class="choice" :aria-pressed="past" @click="past = true">Finished</button></div>

        <p v-if="list.error" class="panel p-6">{{ list.error }} <button class="btn btn-small ml-2" @click="list.reload">Try again</button></p>
        <p v-else-if="!list.data" class="py-16 text-center text-soft">Loading</p>
        <p v-else-if="!list.data.data.length" class="panel p-10 text-center text-soft">{{ past ? 'No finished orders yet.' : 'No orders right now. New ones appear here with a sound.' }}</p>
        <div v-else class="grid items-start gap-4 md:grid-cols-2 2xl:grid-cols-3">
            <article v-for="o in list.data.data" :key="o.id" class="panel p-4" :class="{ '!border-2 !border-chilli': o.status === 'new' }">
                <header class="flex items-start justify-between gap-3">
                    <div><h2>{{ o.number }} <span class="font-normal text-soft">{{ o.type === 'delivery' ? 'Delivery' : 'Pickup' }}</span></h2><p class="text-sm text-soft">{{ dateTime(o.created_at) }}<template v-if="o.invoice_no">, bill {{ o.invoice_no }}</template></p></div>
                    <span class="tag" :class="{ new: 'bg-chilli text-white', completed: 'bg-leaf-soft text-leaf', rejected: 'bg-line', cancelled: 'bg-line' }[o.status] ?? 'bg-mango-soft'">{{ STATES[o.status] }}</span>
                </header>
                <div class="mt-3">
                    <p class="font-semibold">{{ o.customer_name }}</p>
                    <p v-if="o.address">{{ o.address }}<span class="block font-semibold">{{ o.area }}</span></p>
                    <p v-if="o.note" class="mt-2 rounded-lg bg-mango-soft p-2">{{ o.note }}</p>
                    <div class="mt-2 flex flex-wrap gap-2"><a class="btn btn-small" :href="`tel:${o.customer_phone}`">Call {{ o.customer_phone }}</a><a class="btn btn-small" :href="whatsapp(o.customer_phone)" target="_blank" rel="noopener">WhatsApp</a><a v-if="o.lat" class="btn btn-small" :href="`https://www.google.com/maps/dir/?api=1&destination=${o.lat},${o.lng}`" target="_blank" rel="noopener">Map</a></div>
                </div>
                <ul class="mt-3 border-t border-dashed border-line pt-2">
                    <li v-for="(i, n) in o.items" :key="n" class="flex justify-between gap-3 py-1"><span><strong>{{ i.quantity }}x {{ i.name }}</strong><span v-for="e in i.extras ?? []" :key="e.name" class="block text-sm text-soft">+ {{ e.quantity > 1 ? `${e.quantity} x ` : '' }}{{ e.name }}</span><span v-if="i.contents" class="block text-sm text-soft">{{ i.contents.map((c) => `${c.quantity} ${c.name}`).join(', ') }}</span></span><span>{{ amount(i.line_total) }}</span></li>
                </ul>
                <dl class="mt-1 border-t border-dashed border-line pt-2">
                    <div v-if="o.type === 'delivery'" class="flex justify-between"><dt>Delivery</dt><dd>{{ o.delivery_charge ? amount(o.delivery_charge) : 'Free' }}</dd></div>
                    <div class="flex justify-between text-lg font-bold"><dt>Total, cash</dt><dd>{{ rs(o.total) }}</dd></div>
                </dl>
                <p v-if="o.reject_reason" class="mt-2 text-chilli">Rejected: {{ o.reject_reason }}</p>
                <footer class="mt-3 flex flex-wrap gap-2">
                    <template v-if="o.status === 'new' && auth.can('orders.manage')"><button class="btn text-chilli" :disabled="busy" @click="rejecting = { order: o, reason: '' }">Reject</button><button class="btn btn-main flex-1" :disabled="busy" @click="act(o, 'accept', null, 'Order accepted, stock updated')">Accept</button></template>
                    <template v-else>
                        <button v-if="o.sale_id" class="btn" :disabled="busy" @click="run(() => showBill(o))">Bill</button>
                        <RouterLink v-if="nextStep(o) && auth.can('sales.cancel')" class="btn text-chilli" :to="`/sales?sale=${o.sale_id}`">Cancel</RouterLink>
                        <button v-if="nextStep(o) && auth.can('orders.manage')" class="btn btn-main flex-1" :disabled="busy" @click="act(o, 'advance')">{{ nextStep(o) }}</button>
                    </template>
                </footer>
                <p v-if="nextStep(o) && !auth.can('sales.cancel')" class="mt-2 text-sm text-soft">Customer refused it? Ask an Admin or Manager to cancel the sale.</p>
            </article>
        </div>
        <Pager v-model="page" :data="list.data" />

        <Modal v-if="bill" :title="`Bill ${bill.invoice_no}`" @close="bill = null">
            <div class="torn mx-auto max-w-xs border-x border-t border-line bg-white p-4"><BillPaper :sale="bill" /></div>
            <template #footer><PrintButtons :sale="bill" class="w-full" /></template>
        </Modal>
        <Modal v-if="rejecting" :title="`Reject ${rejecting.order.number}?`" @close="rejecting = null">
            <form id="reject" @submit.prevent="act(rejecting.order, 'reject', { reason: rejecting.reason }, 'Order rejected')">
                <div class="mb-3 flex flex-wrap gap-2"><button v-for="r in ['No answer on the phone', 'Item finished', 'Too far to deliver', 'Kitchen is closed']" :key="r" type="button" class="choice" :aria-pressed="rejecting.reason === r" @click="rejecting.reason = r">{{ r }}</button></div>
                <Field v-model="rejecting.reason" label="Reason" maxlength="255" required hint="The customer sees this" />
            </form>
            <template #footer><button form="reject" class="btn btn-bad" :disabled="busy">Reject order</button></template>
        </Modal>
    </div>
</template>
