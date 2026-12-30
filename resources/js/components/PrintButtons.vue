<script setup>
import { ref } from 'vue';
import { api } from '../lib/api';
import { printBill } from '../lib/print';
import { useAction } from '../lib/ui';
import { useCatalog } from '../stores/catalog';
import Icon from './Icon.vue';

const props = defineProps({ sale: { type: Object, required: true } });
// Each device remembers its own printer size; the shop setting is the starting point.
const paper = ref(localStorage.getItem('paper') || useCatalog().settings.paper_size || '80mm');
const remember = () => localStorage.setItem('paper', paper.value);
const { busy, run } = useAction();
const pdf = () => run(() => api.download(`/sales/${props.sale.id}/pdf`, { paper: paper.value }, `${props.sale.invoice_no}.pdf`));
</script>
<template>
    <div class="flex flex-wrap gap-2">
        <select v-model="paper" class="input !w-auto" aria-label="Paper size" @change="remember"><option value="58mm">58 mm</option><option value="80mm">80 mm</option><option value="a6">A6</option><option value="a5">A5</option><option value="a4">A4</option></select>
        <button class="btn btn-main flex-1" @click="printBill(sale, paper)"><Icon name="print" />Print bill</button>
        <button v-if="sale.id" class="btn" :disabled="busy" @click="pdf">PDF</button>
    </div>
</template>
