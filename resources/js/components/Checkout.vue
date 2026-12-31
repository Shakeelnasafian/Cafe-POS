<script setup>
import { computed, reactive, ref } from 'vue';
import { totals } from '../lib/cart';
import { ORDER_TYPES, PAYMENTS, rs } from '../lib/format';
import { explain, toast, useAction } from '../lib/ui';
import { useCatalog } from '../stores/catalog';
import { useQueue } from '../stores/queue';
import Field from './Field.vue';
import Modal from './Modal.vue';

const props = defineProps({ lines: Array });
const emit = defineEmits(['close', 'done', 'repriced']);
const queue = useQueue();
const catalog = useCatalog();
const form = reactive({ order_type: 'takeaway', customer_name: '', customer_phone: '', note: '', discount_type: 'percent', discount_value: null, payment_method: 'cash', payment_reference: '', amount_received: null });
const sum = computed(() => totals(props.lines, { type: form.discount_type, value: form.discount_value }));
const quick = computed(() => [...new Set([100, 500, 1000, 5000].map((n) => Math.ceil(sum.value.total / n) * n))].filter((n) => n > sum.value.total));
const change = computed(() => (form.payment_method === 'cash' && form.amount_received ? form.amount_received - sum.value.total : 0));

const { busy, run } = useAction();
// Stays in this window until the next try, because the cashier must act on it.
const problem = ref('');
const pay = () => run(async () => {
    problem.value = '';
    try {
        emit('done', await queue.submit(props.lines, form));
    } catch (error) {
        if (error.status !== 409) return (problem.value = explain(error));
        await catalog.refresh();
        emit('repriced');
        toast('Menu prices changed. The bill is updated; tell the customer the new total.', 'bad');
    }
});
</script>
<template>
    <Modal title="Take payment" @close="busy || emit('close')">
        <form id="checkout" class="space-y-5" @submit.prevent="pay">
            <div class="grid grid-cols-3 gap-2"><button v-for="(name, key) in ORDER_TYPES" :key="key" type="button" class="choice" :aria-pressed="form.order_type === key" @click="form.order_type = key">{{ name }}</button></div>
            <fieldset>
                <legend class="label">Payment</legend>
                <div class="grid grid-cols-3 gap-2"><button v-for="(name, key) in PAYMENTS" :key="key" type="button" class="choice" :aria-pressed="form.payment_method === key" @click="form.payment_method = key">{{ name }}</button></div>
            </fieldset>
            <div v-if="form.payment_method === 'cash'">
                <Field v-model="form.amount_received" label="Cash received" type="number" min="0" :placeholder="`${sum.total} (exact)`" />
                <div class="mt-2 flex gap-2"><button v-for="n in quick" :key="n" type="button" class="btn btn-small flex-1" @click="form.amount_received = n">{{ rs(n) }}</button></div>
            </div>
            <Field v-else v-model="form.payment_reference" label="Reference number (optional)" />
            <div class="flex items-end gap-2">
                <Field v-model="form.discount_value" class="flex-1" label="Discount" type="number" min="0" :max="form.discount_type === 'percent' ? 100 : null" placeholder="0" />
                <button type="button" class="choice w-14" :aria-pressed="form.discount_type === 'percent'" @click="form.discount_type = 'percent'">%</button>
                <button type="button" class="choice w-14" :aria-pressed="form.discount_type === 'fixed'" @click="form.discount_type = 'fixed'">Rs</button>
            </div>
            <details>
                <summary class="min-h-9 cursor-pointer font-semibold">Customer and note</summary>
                <div class="mt-2 grid gap-3 sm:grid-cols-2"><Field v-model="form.customer_name" label="Name" maxlength="100" /><Field v-model="form.customer_phone" label="Phone" type="tel" maxlength="30" /><Field v-model="form.note" class="sm:col-span-2" label="Note" maxlength="255" /></div>
            </details>
            <dl class="border-t border-dashed border-line pt-3">
                <template v-if="sum.discount"><div class="flex justify-between"><dt>Subtotal</dt><dd>{{ rs(sum.subtotal) }}</dd></div><div class="flex justify-between"><dt>Discount</dt><dd>-{{ rs(sum.discount) }}</dd></div></template>
                <div class="flex justify-between text-2xl font-bold"><dt>Total</dt><dd>{{ rs(sum.total) }}</dd></div>
                <div v-if="change > 0" class="flex justify-between text-lg font-semibold"><dt>Change to give</dt><dd>{{ rs(change) }}</dd></div>
                <p v-if="change < 0" class="font-semibold text-chilli">{{ rs(-change) }} short of the total.</p>
            </dl>
        </form>
        <template #footer><p v-if="problem" class="max-h-[30dvh] w-full overflow-y-auto rounded-lg bg-chilli-soft p-3 font-semibold whitespace-pre-line text-chilli" role="alert">{{ problem }}</p><button form="checkout" class="btn btn-main min-h-14 w-full text-lg" :disabled="busy || change < 0">{{ busy ? 'Saving' : `Complete sale, ${rs(sum.total)}` }}</button></template>
    </Modal>
</template>
