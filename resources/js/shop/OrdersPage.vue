<script setup>
import { computed, reactive, ref } from 'vue';
import Field from '../components/Field.vue';
import Icon from '../components/Icon.vue';
import { api } from '../lib/api';
import { dateTime, rs } from '../lib/format';
import { explain, useAction } from '../lib/ui';
import { isActive, statusText, stepsOf } from './orders';

/** The customer's own page: who this phone orders as, and its orders. There is no login. */
const props = defineProps({ orders: Object });
const emit = defineEmits(['menu', 'open']);
if (props.orders.loaded) props.orders.reload();
const active = computed(() => props.orders.list.filter(isActive));
const past = computed(() => props.orders.list.filter((o) => !isActive(o)));
// Written at checkout and kept on this phone only.
const me = (() => {
    try {
        return JSON.parse(localStorage.getItem('shop-details')) ?? {};
    } catch {
        return {};
    }
})();
const what = (o) => o.items.map((i) => `${i.quantity}x ${i.name}`).join(', ');
const reached = (o) => stepsOf(o).findIndex(([key]) => key === o.status);

// An order made on another phone, or before this phone kept a list.
const form = reactive({ number: '', phone: '' });
const problem = ref('');
const { busy, run } = useAction();
const find = () => run(async () => {
    problem.value = '';
    if (!form.number.trim() || !form.phone.trim()) return (problem.value = 'Enter the order number and the mobile number you ordered with.');
    try {
        const { data } = await api.post('/shop/orders/find', form);
        props.orders.remember(data);
        emit('open', data.token);
    } catch (error) {
        problem.value = explain(error);
    }
});
</script>
<template>
    <main class="mx-auto max-w-xl px-4 pt-6">
        <div class="flex items-center gap-4">
            <span class="grid size-14 shrink-0 place-items-center rounded-full bg-mango"><Icon name="person" class="!size-7" /></span>
            <div class="min-w-0"><h2 class="truncate text-3xl leading-tight">{{ me.customer_name || 'My profile' }}</h2><p v-if="me.customer_phone" class="text-soft">{{ me.customer_phone }}</p></div>
        </div>
        <div v-if="orders.error && !orders.list.length" class="py-6"><p>{{ orders.error }}</p><button class="btn mt-3" @click="orders.reload">Try again</button></div>
        <p v-else-if="!orders.loaded" class="py-10 text-center text-soft">Loading your orders</p>
        <div v-else-if="!orders.list.length" class="py-8 text-center">
            <span class="mx-auto grid size-20 place-items-center rounded-full bg-mango"><Icon name="bill" class="!size-10" /></span>
            <p class="mt-4 text-xl font-bold">No orders on this phone yet</p>
            <p class="mt-1 text-soft">When you order, you can follow it here.</p>
            <button class="btn btn-main mt-5 min-h-12 w-full text-lg" @click="emit('menu')">See the menu</button>
        </div>
        <template v-else>
            <section v-if="active.length" class="mt-6" aria-labelledby="active-orders">
                <h3 id="active-orders" class="sign text-xl font-bold">In progress</h3>
                <ul class="mt-2 space-y-3">
                    <li v-for="o in active" :key="o.token">
                        <a :href="`/order/${o.token}`" class="block rounded-2xl bg-mango-soft p-4" @click.prevent="emit('open', o.token)">
                            <strong class="block text-xl leading-tight">{{ statusText(o) }}</strong>
                            <span class="mt-3 flex gap-1.5" aria-hidden="true"><span v-for="(s, i) in stepsOf(o)" :key="s[0]" class="h-2 flex-1 rounded-full" :class="i <= reached(o) ? 'bg-leaf' : 'bg-white'"></span></span>
                            <span class="mt-3 flex justify-between gap-3 font-semibold"><span>Order {{ o.number }}</span><span>{{ rs(o.total) }}</span></span>
                            <span class="line-clamp-2 text-sm">{{ what(o) }}</span>
                            <span class="btn btn-main mt-3 w-full">Track order</span>
                        </a>
                    </li>
                </ul>
            </section>
            <section v-if="past.length" class="mt-6" aria-labelledby="past-orders">
                <h3 id="past-orders" class="sign text-xl font-bold">Previous orders</h3>
                <ul class="mt-1 border-t border-line">
                    <li v-for="o in past" :key="o.token" class="border-b border-line">
                        <a :href="`/order/${o.token}`" class="block py-3" @click.prevent="emit('open', o.token)">
                            <span class="flex justify-between gap-3 font-bold"><span>Order {{ o.number }}</span><span>{{ rs(o.total) }}</span></span>
                            <span class="line-clamp-2">{{ what(o) }}</span>
                            <span class="mt-1 flex items-center justify-between gap-3 text-sm"><span class="text-soft">{{ dateTime(o.created_at) }}</span><span class="tag" :class="o.status === 'completed' ? 'bg-good-soft text-good' : 'bg-chilli-soft text-chilli'">{{ statusText(o) }}</span></span>
                        </a>
                    </li>
                </ul>
            </section>
        </template>
        <details class="mt-8 rounded-xl border border-line p-4" :open="orders.loaded && !orders.list.length">
            <summary class="cursor-pointer font-bold">Cannot see your order?</summary>
            <p class="mt-2 text-sm text-soft">This list shows orders made on this phone. Find any other order here.</p>
            <form novalidate class="mt-3 space-y-3" @submit.prevent="find">
                <Field v-model="form.number" label="Order number" maxlength="20" placeholder="W-0012" autocomplete="off" />
                <Field v-model="form.phone" label="Mobile number you ordered with" type="tel" maxlength="20" autocomplete="tel" placeholder="0300 1234567" />
                <p v-if="problem" class="font-semibold text-chilli" role="alert">{{ problem }}</p>
                <button class="btn w-full" :disabled="busy">{{ busy ? 'Please wait' : 'Find my order' }}</button>
            </form>
        </details>
    </main>
</template>
