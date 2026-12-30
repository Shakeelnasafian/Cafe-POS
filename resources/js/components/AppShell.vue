<script setup>
import { computed, ref, watch } from 'vue';
import { useRoute, useRouter } from 'vue-router';
import { api } from '../lib/api';
import { ROLES } from '../lib/format';
import { useAction } from '../lib/ui';
import { pages } from '../router';
import { useAuth } from '../stores/auth';
import { useCatalog } from '../stores/catalog';
import { useOrders } from '../stores/orders';
import { useQueue } from '../stores/queue';
import Field from './Field.vue';
import Icon from './Icon.vue';
import Modal from './Modal.vue';

const auth = useAuth();
const queue = useQueue();
const catalog = useCatalog();
const orders = useOrders();
const route = useRoute();
const router = useRouter();
const open = ref(false);
const allowed = computed(() => pages.filter((p) => auth.can(p.can)));
const groups = computed(() => Object.entries(Object.groupBy ? Object.groupBy(allowed.value, (p) => p.group ?? '') : allowed.value.reduce((g, p) => ((g[p.group ?? ''] ??= []).push(p), g), {})));
const tabs = computed(() => allowed.value.slice(0, 4));
watch(() => route.path, () => (open.value = false));

const unsent = computed(() => queue.sales.filter((s) => s.state !== 'sending').length);

const { busy, run } = useAction();
const account = ref(false);
const password = ref({});
const changePassword = () => run(async () => {
    await api.put('/me/password', password.value);
    account.value = false;
    password.value = {};
}, 'Password changed');
const logout = () => run(async () => {
    await auth.logout();
    router.push('/login');
});
</script>

<template>
    <div class="flex h-dvh flex-col lg:flex-row">
        <nav class="hidden w-56 shrink-0 flex-col overflow-y-auto bg-leaf-deep px-3 py-4 text-white lg:flex" aria-label="Main">
            <img src="/logo.svg" width="500" height="336" class="mx-auto mb-4 w-40 shrink-0" :alt="catalog.settings.business_name || 'Watan Cafe'" />
            <template v-for="[group, items] in groups" :key="group">
                <p v-if="group" class="px-3 pt-4 pb-1 text-sm text-white/65">{{ group }}</p>
                <RouterLink v-for="p in items" :key="p.path" :to="p.path" class="flex min-h-10 shrink-0 items-center gap-3 rounded-lg px-3 font-medium text-white/90 hover:bg-white/10" active-class="!bg-mango !text-ink">
                    <Icon :name="p.icon" />{{ p.name }}
                </RouterLink>
            </template>
            <button class="mt-auto flex min-h-12 shrink-0 items-center gap-3 rounded-lg px-3 pt-2 text-left hover:bg-white/10" @click="account = true">
                <span class="min-w-0"><span class="block truncate font-semibold">{{ auth.user.name }}</span><span class="block text-sm text-white/65">{{ ROLES[auth.user.role] }}</span></span>
            </button>
        </nav>

        <div class="flex min-h-0 min-w-0 flex-1 flex-col">
            <div v-if="!auth.online || unsent" class="flex shrink-0 flex-wrap items-center gap-x-3 px-4 py-2 text-sm font-semibold" :class="queue.rejected.length ? 'bg-chilli text-white' : 'bg-mango text-ink'">
                <span v-if="!auth.online">Working without internet.</span>
                <span v-if="queue.waiting.length">{{ queue.waiting.length }} {{ queue.waiting.length === 1 ? 'sale' : 'sales' }} saved on this device, waiting to send.</span>
                <span v-if="queue.rejected.length">{{ queue.rejected.length }} saved {{ queue.rejected.length === 1 ? 'sale needs' : 'sales need' }} attention.</span>
                <RouterLink v-if="unsent && auth.can('sales.view')" to="/sales" class="underline">See them</RouterLink>
            </div>
            <RouterLink v-if="orders.waiting && route.path !== '/orders'" to="/orders" class="flex min-h-12 shrink-0 items-center justify-between gap-3 bg-chilli px-4 text-lg font-bold text-white"><span>{{ orders.waiting }} new online {{ orders.waiting === 1 ? 'order' : 'orders' }}</span><span class="underline">Open</span></RouterLink>
            <main class="min-h-0 flex-1 overflow-y-auto"><slot /></main>
        </div>

        <nav class="grid shrink-0 auto-cols-fr grid-flow-col border-t border-line bg-white pb-[env(safe-area-inset-bottom)] lg:hidden" aria-label="Main">
            <RouterLink v-for="p in tabs" :key="p.path" :to="p.path" class="flex min-h-14 flex-col items-center justify-center text-xs font-semibold text-soft" active-class="!text-leaf"><Icon :name="p.icon" />{{ p.name }}</RouterLink>
            <button class="flex min-h-14 flex-col items-center justify-center text-xs font-semibold text-soft" @click="open = true"><Icon name="more" />More</button>
        </nav>

        <Modal v-if="open" :title="auth.user.name" @close="open = false">
            <template v-for="[group, items] in groups" :key="group">
                <p v-if="group" class="pt-3 pb-1 text-sm text-soft">{{ group }}</p>
                <div class="grid grid-cols-2 gap-1">
                    <RouterLink v-for="p in items" :key="p.path" :to="p.path" class="flex min-h-11 items-center gap-2 rounded-lg px-2 font-medium" active-class="bg-leaf-soft"><Icon :name="p.icon" />{{ p.name }}</RouterLink>
                </div>
            </template>
            <button class="btn mt-4 w-full" @click="open = false; account = true">Password and sign out</button>
        </Modal>

        <Modal v-if="account" :title="auth.user.name" @close="account = false">
            <form class="space-y-3" @submit.prevent="changePassword">
                <h3 class="font-bold">Change password</h3>
                <Field v-model="password.current_password" label="Current password" type="password" autocomplete="current-password" required />
                <Field v-model="password.password" label="New password" type="password" autocomplete="new-password" minlength="8" hint="8 characters or more" required />
                <Field v-model="password.password_confirmation" label="New password again" type="password" autocomplete="new-password" required />
                <button class="btn btn-main w-full" :disabled="busy">Change password</button>
            </form>
            <div class="mt-5 border-t border-line pt-4">
                <p v-if="unsent" class="mb-3 rounded-lg bg-mango-soft p-3 text-sm">{{ unsent }} saved sales have not been sent. They stay on this device and are sent after the next admin or cashier signs in here.</p>
                <button class="btn w-full" :disabled="busy" @click="logout"><Icon name="out" />Sign out</button>
            </div>
        </Modal>
    </div>
</template>
