<script setup>
import { onMounted, onUnmounted, watch } from 'vue';
import { useRouter } from 'vue-router';
import AppShell from './components/AppShell.vue';
import BillPaper from './components/BillPaper.vue';
import { whenReachChanges, whenSessionExpires } from './lib/api';
import { printing } from './lib/print';
import { toast, toasts } from './lib/ui';
import { useAuth } from './stores/auth';
import { useCatalog } from './stores/catalog';
import { useQueue } from './stores/queue';

const auth = useAuth();
const queue = useQueue();
const catalog = useCatalog();
const router = useRouter();

whenReachChanges((ok) => (auth.online = ok));
whenSessionExpires(() => {
    if (!auth.user) return;
    auth.forget();
    toast('Your session ended. Sign in again.', 'bad');
    router.push('/login');
});

const tick = async () => {
    if (!auth.user) return;
    if (!auth.online) await auth.refresh();
    if (auth.online && queue.sales.some((s) => s.state !== 'rejected')) await queue.sync();
};
const wentOffline = () => (auth.online = false);
let timer;
let menuTimer;
onMounted(async () => {
    window.addEventListener('online', tick);
    window.addEventListener('offline', wentOffline);
    timer = setInterval(tick, 20000);
    // Other tills pick up price and menu changes without reloading.
    menuTimer = setInterval(() => auth.user && auth.online && catalog.refresh().catch(() => {}), 300000);
    await queue.load();
    await auth.refresh();
    tick();
});
onUnmounted(() => {
    clearInterval(timer);
    clearInterval(menuTimer);
    window.removeEventListener('online', tick);
    window.removeEventListener('offline', wentOffline);
});

watch(() => auth.user?.id, (id) => id && catalog.load().catch(() => {}), { immediate: true });
watch(() => auth.user?.id, (id) => id && queue.sync());
watch(() => queue.justSynced, (n) => {
    if (!n) return;
    toast(n === 1 ? '1 saved sale sent to the server' : `${n} saved sales sent to the server`);
    queue.justSynced = 0;
});
</script>

<template>
    <AppShell v-if="auth.user && $route.path !== '/login'"><RouterView :key="$route.path" /></AppShell>
    <RouterView v-else />

    <div class="pointer-events-none fixed inset-x-0 bottom-20 z-50 flex flex-col items-center gap-2 px-4 lg:bottom-6" role="status" aria-live="polite">
        <p v-for="t in toasts" :key="t.id" class="max-w-md rounded-lg px-4 py-3 font-semibold text-white shadow-lg" :class="t.kind === 'bad' ? 'bg-chilli' : 'bg-leaf-deep'">{{ t.message }}</p>
    </div>

    <div id="print-area"><BillPaper v-if="printing" :sale="printing.sale" :paper="printing.paper" /></div>
</template>
