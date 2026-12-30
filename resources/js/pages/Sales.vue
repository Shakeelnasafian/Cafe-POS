<script setup>
import { reactive, ref, watch } from 'vue';
import { useRoute } from 'vue-router';
import BillPaper from '../components/BillPaper.vue';
import DataTable from '../components/DataTable.vue';
import DateRange from '../components/DateRange.vue';
import Field from '../components/Field.vue';
import Modal from '../components/Modal.vue';
import PageHead from '../components/PageHead.vue';
import Pager from '../components/Pager.vue';
import PrintButtons from '../components/PrintButtons.vue';
import { api } from '../lib/api';
import { dateTime, isoDate, PAYMENTS, rs } from '../lib/format';
import { useAction, useLoad } from '../lib/ui';
import { useAuth } from '../stores/auth';
import { useQueue } from '../stores/queue';

const auth = useAuth();
const queue = useQueue();
const review = ref(!!useRoute().query.review);
const range = ref({ from: isoDate(new Date(Date.now() - (review.value ? 60 : 6) * 864e5)), to: isoDate() });
const filter = reactive({ search: '', status: '' });
const page = ref(1);
const list = useLoad(() => api.get('/sales', { ...range.value, ...filter, review: review.value, page: page.value }));
let wait;
watch([range, filter, review], () => {
    clearTimeout(wait);
    wait = setTimeout(() => (page.value === 1 ? list.reload() : (page.value = 1)), 300);
});
watch(page, list.reload);

const sale = ref(null);
const cancelling = ref(null);
const { busy, run } = useAction();
const open = (row) => run(async () => (sale.value = (await api.get(`/sales/${row.id}`)).data));
const wanted = useRoute().query.sale;
if (wanted) open({ id: wanted });
const cancel = () => run(async () => {
    sale.value = (await api.post(`/sales/${sale.value.id}/cancel`, cancelling.value)).data;
    cancelling.value = null;
    list.reload();
}, 'Sale cancelled');
const columns = [
    { key: 'invoice_no', label: 'Bill' }, { key: 'sold_at', label: 'Time', type: 'datetime' }, { key: 'cashier', label: 'Cashier' },
    { key: 'payment_method', label: 'Paid by' }, { key: 'status', label: 'Status' }, { key: 'total', label: 'Total', type: 'money' },
];
</script>
<template>
    <div class="p-4 lg:p-6">
        <PageHead title="Sales" />

        <section v-if="queue.sales.length" class="panel mb-5 border-mango p-4">
            <div class="flex flex-wrap items-center justify-between gap-2"><h2>On this device, not sent yet</h2><button v-if="auth.can('sales.create')" class="btn btn-small" :disabled="queue.syncing" @click="queue.sync()">{{ queue.syncing ? 'Sending' : 'Send now' }}</button></div>
            <ul class="divide-y divide-line">
                <li v-for="s in queue.sales" :key="s.uuid" class="flex flex-wrap items-center justify-between gap-2 py-3">
                    <span><button class="font-semibold underline" @click="sale = s.bill">Bill {{ s.bill.offline_ref }}</button> <span class="text-soft">{{ dateTime(s.bill.sold_at) }}, {{ s.bill.cashier }}</span><span v-if="s.error" class="block text-chilli">Not accepted: {{ s.error }}</span></span>
                    <span class="flex items-center gap-3"><strong>{{ rs(s.bill.total) }}</strong><button v-if="s.state === 'rejected' && auth.can('sales.create')" class="btn btn-small" @click="queue.retry(s.uuid)">Try again</button></span>
                </li>
            </ul>
        </section>

        <div class="mb-4 flex flex-wrap items-center gap-2">
            <input v-model="filter.search" type="search" class="input sm:!w-64" placeholder="Bill number, name or phone" aria-label="Search sales" />
            <DateRange v-model="range" />
            <select v-model="filter.status" class="input !w-auto" aria-label="Status"><option value="">All sales</option><option value="completed">Completed</option><option value="pending">Not paid yet</option><option value="cancelled">Cancelled</option></select>
            <Field v-if="auth.can('finance.view')" v-model="review" type="checkbox" label="Needs checking" />
        </div>
        <DataTable :columns="columns" :rows="list.data?.data" :loading="list.loading" :error="list.error" clickable empty="No sales match." @open="open" @retry="list.reload">
            <template #invoice_no="{ row }">{{ row.invoice_no }}<span v-if="row.offline_ref" class="ml-1 text-sm font-normal text-soft">({{ row.offline_ref }})</span></template>
            <template #payment_method="{ row }">{{ PAYMENTS[row.payment_method] }}</template>
            <template #status="{ row }"><span class="tag" :class="{ cancelled: 'bg-chilli-soft text-chilli', pending: 'bg-mango-soft', completed: 'bg-leaf-soft text-leaf' }[row.status]">{{ { cancelled: 'Cancelled', pending: 'Not paid yet', completed: 'Completed' }[row.status] }}</span><span v-if="row.review_note" class="tag ml-1 bg-mango-soft">Check</span></template>
        </DataTable>
        <Pager v-model="page" :data="list.data" />

        <Modal v-if="sale" :title="sale.invoice_no ?? `Bill ${sale.offline_ref}`" @close="sale = null; cancelling = null">
            <template v-if="!cancelling">
                <p v-if="sale.review_note" class="mb-4 rounded-lg bg-mango-soft p-3">{{ sale.review_note }}</p>
                <p v-if="sale.status === 'cancelled'" class="mb-4 rounded-lg bg-chilli-soft p-3">Cancelled by {{ sale.cancelled_by }}, {{ dateTime(sale.cancelled_at) }}: {{ sale.cancel_reason }}. {{ sale.food_made ? 'Ingredients recorded as wastage.' : 'Ingredients put back in stock.' }}</p>
                <div class="torn mx-auto max-w-xs border-x border-t border-line bg-white p-4"><BillPaper :sale="sale" /></div>
                <p v-if="sale.cost_total !== undefined && sale.status === 'completed'" class="mt-4 text-center">Ingredient cost {{ rs(sale.cost_total) }}, profit <strong>{{ rs(sale.total - sale.cost_total) }}</strong></p>
            </template>
            <form v-else id="cancel" class="space-y-4" @submit.prevent="cancel">
                <Field v-model="cancelling.reason" label="Why is this sale being cancelled?" maxlength="255" required />
                <fieldset>
                    <legend class="label">Was the food already made?</legend>
                    <div class="grid gap-2">
                        <button type="button" class="choice py-2 text-left" :aria-pressed="cancelling.food_made === false" @click="cancelling.food_made = false">No<span class="block text-sm font-normal">Ingredients go back into stock.</span></button>
                        <button type="button" class="choice py-2 text-left" :aria-pressed="cancelling.food_made === true" @click="cancelling.food_made = true">Yes<span class="block text-sm font-normal">Ingredients are recorded as wastage.</span></button>
                    </div>
                </fieldset>
            </form>
            <template #footer>
                <template v-if="cancelling"><button class="btn" @click="cancelling = null">Keep the sale</button><button form="cancel" class="btn btn-bad" :disabled="busy || cancelling.food_made === null">Cancel this sale</button></template>
                <template v-else><button v-if="sale.id && sale.status !== 'cancelled' && auth.can('sales.cancel')" class="btn text-chilli" @click="cancelling = { reason: '', food_made: null }">Cancel sale</button><PrintButtons :sale="sale" class="flex-1" /></template>
            </template>
        </Modal>
    </div>
</template>
