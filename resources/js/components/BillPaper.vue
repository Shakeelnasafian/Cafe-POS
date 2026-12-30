<script setup>
import { computed } from 'vue';
import { amount, dateTime, ORDER_TYPES, PAYMENTS } from '../lib/format';
import { useCatalog } from '../stores/catalog';

const props = defineProps({ sale: { type: Object, required: true }, paper: { type: String, default: '80mm' } });
const shop = computed(() => useCatalog().settings);
const size = computed(() => ({ '58mm': '11px', '80mm': '13px' })[props.paper] ?? '14px');
</script>
<template>
    <article class="mx-auto max-w-[120mm] leading-snug" :style="{ fontSize: size }">
        <header class="text-center">
            <img src="/logo-bill.png" width="500" height="336" class="mx-auto mb-1 w-[36mm]" :alt="shop.business_name" />
            <p v-if="shop.business_address">{{ shop.business_address }}</p>
            <p v-if="shop.business_phone">{{ shop.business_phone }}</p>
        </header>
        <div class="my-2 border-t border-dashed border-current" />
        <p class="flex justify-between gap-2"><strong>{{ sale.invoice_no ?? `Bill ${sale.offline_ref}` }}</strong><span>{{ ORDER_TYPES[sale.order_type] }}</span></p>
        <p v-if="sale.invoice_no && sale.offline_ref">Bill {{ sale.offline_ref }}</p>
        <p>{{ dateTime(sale.sold_at) }}</p>
        <p>Cashier: {{ sale.cashier }}</p>
        <p v-if="sale.customer_name || sale.customer_phone">Customer: {{ sale.customer_name }} {{ sale.customer_phone }}</p>
        <p v-if="sale.customer_address">Address: {{ sale.customer_address }}</p>
        <p v-if="sale.note">Note: {{ sale.note }}</p>
        <p v-if="sale.status === 'cancelled'" class="text-center font-bold">Cancelled</p>
        <div class="my-2 border-t border-dashed border-current" />
        <div v-for="(item, i) in sale.items" :key="i" class="mb-1 flex gap-2">
            <span class="w-6 shrink-0">{{ item.quantity }}x</span>
            <div class="min-w-0 flex-1">
                <p>{{ item.name }}</p>
                <p v-for="e in item.extras ?? []" :key="e.name" class="text-[.9em]">+ {{ e.quantity > 1 ? `${e.quantity} x ` : '' }}{{ e.name }}</p>
                <p v-for="c in item.contents ?? []" :key="c.name" class="text-[.9em]">{{ c.quantity }} x {{ c.name }}</p>
            </div>
            <span>{{ amount(item.line_total) }}</span>
        </div>
        <div class="my-2 border-t border-dashed border-current" />
        <template v-if="sale.discount_amount > 0 || sale.delivery_charge > 0">
            <p class="flex justify-between"><span>Subtotal</span><span>{{ amount(sale.subtotal) }}</span></p>
            <p v-if="sale.discount_amount > 0" class="flex justify-between"><span>Discount</span><span>-{{ amount(sale.discount_amount) }}</span></p>
            <p v-if="sale.delivery_charge > 0" class="flex justify-between"><span>Delivery</span><span>{{ amount(sale.delivery_charge) }}</span></p>
        </template>
        <p class="flex justify-between text-[1.4em] font-bold"><span>Total</span><span>Rs {{ amount(sale.total) }}</span></p>
        <p v-if="sale.status === 'pending'" class="flex justify-between font-bold"><span>Collect in cash</span><span>{{ amount(sale.total) }}</span></p>
        <p v-else class="flex justify-between"><span>Paid ({{ PAYMENTS[sale.payment_method] }})</span><span>{{ amount(sale.amount_received) }}</span></p>
        <p v-if="sale.change_due > 0" class="flex justify-between"><span>Change</span><span>{{ amount(sale.change_due) }}</span></p>
        <p class="mt-3 text-center">{{ shop.bill_footer }}</p>
    </article>
</template>
