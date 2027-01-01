<script setup>
import { computed, onUnmounted } from 'vue';
import Icon from '../components/Icon.vue';
import { api, Notice } from '../lib/api';
import { amount, clockTime, dateTime, rs } from '../lib/format';
import { useLoad } from '../lib/ui';
import { isActive, statusText, stepsOf } from './orders';

const props = defineProps({ token: String, phone: String, whatsapp: String });
const emit = defineEmits(['menu', 'orders']);
const page = useLoad(() => api.get(`/shop/orders/${props.token}`).catch((error) => {
    throw error.status === 404 ? new Notice('We cannot find this order. Check the link in your order message, or call us.') : error;
}));
const order = computed(() => page.data?.data);
const steps = computed(() => stepsOf(order.value));
const at = computed(() => steps.value.findIndex(([key]) => key === order.value.status));
// A plain link: WhatsApp opens with the order written out, and the customer presses send.
const chat = computed(() => {
    const o = order.value;
    if (!props.whatsapp || !o || !isActive(o)) return null;
    const lines = o.items.map((i) => {
        const parts = [...(i.contents ?? []).map((c) => `${c.quantity} ${c.name}`), ...(i.extras ?? []).map((e) => `+ ${e.quantity > 1 ? `${e.quantity} x ` : ''}${e.name}`)];
        return `${i.quantity}x ${i.name}${parts.length ? ` (${parts.join(', ')})` : ''}: ${rs(i.line_total)}`;
    });
    const delivery = o.type === 'delivery';
    const text = [`Hello, this is my order ${o.number}.`, '', ...lines, ...(delivery ? [`Delivery: ${o.delivery_charge ? rs(o.delivery_charge) : 'Free'}`] : []), `*Total, cash: ${rs(o.total)}*`, '', delivery ? `Delivery, ${o.area}` : 'Pickup', `${location.origin}/order/${o.token}`].join('\n');
    return `https://wa.me/92${props.whatsapp.slice(1)}?text=${encodeURIComponent(text)}`;
});
const timer = setInterval(() => (order.value && !isActive(order.value)) || page.reload(), 20000);
onUnmounted(() => clearInterval(timer));
</script>
<template>
    <main class="mx-auto max-w-xl p-4 pt-6">
        <button class="btn btn-quiet -mt-2 -ml-2 !px-2" @click="emit('orders')"><Icon name="back" />My orders</button>
        <template v-if="order">
            <h2 class="mt-1 text-3xl leading-tight">{{ statusText(order) }}</h2>
            <p class="font-semibold">Order {{ order.number }}</p>
            <p class="text-soft">{{ dateTime(order.created_at) }}, {{ order.type === 'delivery' ? `delivery, ${order.area}` : 'pickup' }}</p>
            <p v-if="order.status === 'rejected'" class="my-5 rounded-xl bg-chilli-soft p-4"><strong>We could not take this order.</strong> {{ order.reject_reason }}</p>
            <p v-else-if="order.status === 'cancelled'" class="my-5 rounded-xl bg-chilli-soft p-4 font-semibold">This order was cancelled.</p>
            <template v-else>
                <p v-if="order.status === 'new'" class="my-5 rounded-xl bg-mango-soft p-4">We have your order and may call to confirm it. This page updates by itself.</p>
                <ol class="my-5"><li v-for="([key, name, time], i) in steps" :key="key" class="relative flex items-center gap-3 py-2.5 text-lg" :class="i <= at ? 'font-bold' : 'text-soft'" :aria-current="i === at ? 'step' : null"><span v-if="i" class="absolute bottom-1/2 left-[0.9375rem] h-full w-0.5" :class="i <= at ? 'bg-leaf' : 'bg-line'"></span><span class="relative z-1 grid size-8 place-items-center rounded-full text-base" :class="i <= at ? 'bg-leaf text-white' : 'bg-line'"><Icon v-if="i < at || key === 'completed' && i === at" name="check" class="!size-5" /><template v-else>{{ i + 1 }}</template></span><span class="flex-1">{{ name }}</span><span v-if="i <= at && time" class="text-sm font-normal text-soft">{{ clockTime(time) }}</span></li></ol>
            </template>
            <div v-if="chat" class="mb-5"><a class="btn btn-main min-h-14 w-full text-lg" :href="chat" target="_blank" rel="noopener"><Icon name="chat" />Send on WhatsApp</a><p class="mt-1 text-center text-sm text-soft">Opens a chat with us with your order written in. Press send there.</p></div>
            <ul class="border-t border-dashed border-line pt-3"><li v-for="(i, n) in order.items" :key="n" class="flex justify-between gap-3 py-1"><span>{{ i.quantity }}x {{ i.name }}<span v-for="e in i.extras ?? []" :key="e.name" class="block text-sm text-soft">+ {{ e.quantity > 1 ? `${e.quantity} x ` : '' }}{{ e.name }}</span><span v-if="i.contents" class="block text-sm text-soft">{{ i.contents.map((c) => `${c.quantity} ${c.name}`).join(', ') }}</span></span><span>{{ amount(i.line_total) }}</span></li></ul>
            <dl class="mt-2 border-t border-dashed border-line pt-2"><div v-if="order.type === 'delivery'" class="flex justify-between"><dt>Delivery</dt><dd>{{ order.delivery_charge ? rs(order.delivery_charge) : 'Free' }}</dd></div><div class="flex justify-between text-xl font-bold"><dt>Total, cash</dt><dd>{{ rs(order.total) }}</dd></div></dl>
        </template>
        <template v-else-if="page.error"><p>{{ page.error }}</p><button class="btn mt-3" @click="page.reload">Try again</button></template>
        <p v-else class="py-10 text-center text-soft">Loading your order</p>
        <div class="mt-6 flex gap-2"><a v-if="phone" class="btn flex-1" :href="`tel:${phone.replace(/\s/g, '')}`">Call us</a><button class="btn flex-1" @click="emit('menu')">Back to the menu</button></div>
    </main>
</template>
