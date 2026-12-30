<script setup>
import { reactive } from 'vue';
import Field from '../components/Field.vue';
import PageHead from '../components/PageHead.vue';
import { api } from '../lib/api';
import { useAction, useLoad } from '../lib/ui';
import { useAuth } from '../stores/auth';
import { useCatalog } from '../stores/catalog';

const auth = useAuth();
const form = reactive({});
const page = useLoad(async () => Object.assign(form, (await api.get('/settings')).data));
const { busy, run } = useAction();
const save = () => run(async () => {
    Object.assign(form, (await api.put('/settings', form)).data);
    await useCatalog().refresh();
}, 'Settings saved');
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
            <button class="btn btn-main" :disabled="busy">Save settings</button>
        </form>
    </div>
</template>
