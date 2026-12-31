<script setup>
import { computed, nextTick, onMounted, onUnmounted, ref, watch } from 'vue';
import Icon from '../components/Icon.vue';
import ItemChooser from '../components/ItemChooser.vue';
import { api } from '../lib/api';
import { addLine, readCart, reprice, totals } from '../lib/cart';
import { rs } from '../lib/format';
import { toast, toasts, useLoad } from '../lib/ui';
import CartSheet from './CartSheet.vue';
import Track from './Track.vue';

// Two pages only: the menu, and one order.
const readToken = () => location.pathname.match(/^\/order\/(\w+)/)?.[1] ?? null;
const token = ref(readToken());
const go = (path) => {
    history.pushState(null, '', path);
    token.value = readToken();
    window.scrollTo(0, 0);
};

const lines = ref(readCart('shop-cart'));
watch(lines, (v) => localStorage.setItem('shop-cart', JSON.stringify(v)), { deep: true });
const lastOrder = ref(localStorage.getItem('last-order'));

const menu = useLoad(async () => {
    const data = await api.get('/shop');
    const gone = reprice(lines.value, data);
    if (gone.length) toast(`No longer on the menu, so taken out of your cart: ${gone.join(', ')}`, 'bad');
    return data;
});
const shop = computed(() => menu.data?.shop);
const phones = computed(() => (shop.value?.phone ?? '').split(',').map((p) => p.trim()).filter(Boolean));
const sections = computed(() => {
    if (!menu.data) return [];
    const { deals, categories, products } = menu.data;
    return [
        ...(deals.length ? [{ id: 'deals', name: 'Deals', deals: deals.map((d) => ({ ...d, type: 'deal' })) }] : []),
        ...categories.map((c) => ({ id: `c${c.id}`, name: c.name, products: products.filter((p) => p.category_id === c.id).map((p) => ({ ...p, type: 'product' })) })).filter((s) => s.products.length),
    ];
});
const clock = (t) => new Date(`2000-01-01T${t}`).toLocaleTimeString('en-US', { hour: 'numeric', minute: '2-digit' }).replace(':00', '');

const choosing = ref(null);
const open = ref(false);
const cart = ref(null);
// The phone's back button closes an open sheet instead of leaving the menu.
const sheet = computed(() => !!choosing.value || open.value);
watch(sheet, (now) => {
    if (now) history.pushState({ sheet: true }, '');
    else if (history.state?.sheet) history.back();
});
function back() {
    // While an order is being sent the cart has to stay, or the customer would not see the result.
    if (cart.value?.busy) return history.pushState({ sheet: true }, '');
    choosing.value = null;
    open.value = false;
    token.value = readToken();
}
onMounted(() => window.addEventListener('popstate', back));
onUnmounted(() => window.removeEventListener('popstate', back));

// Mark the section being read, and keep its name in view on phones.
const bar = ref(null);
const current = ref(null);
function spy() {
    if (!bar.value || token.value) return;
    const line = bar.value.getBoundingClientRect().bottom + 60;
    const passed = sections.value.filter((s) => document.getElementById(s.id)?.getBoundingClientRect().top <= line);
    const atEnd = window.scrollY > 0 && window.innerHeight + window.scrollY >= document.documentElement.scrollHeight - 2;
    current.value = (atEnd ? sections.value.at(-1) : passed.at(-1) ?? sections.value[0])?.id;
}
watch(current, async () => {
    await nextTick();
    const link = bar.value?.querySelector('[aria-current]');
    if (link) bar.value.scrollTo({ left: link.offsetLeft - (bar.value.clientWidth - link.offsetWidth) / 2 });
});
watch([sections, token], () => nextTick(spy));
onMounted(() => window.addEventListener('scroll', spy, { passive: true }));
onUnmounted(() => window.removeEventListener('scroll', spy));
// Without adding a step to the back button for every section.
const jump = (id) => document.getElementById(id).scrollIntoView();

const photos = (deal) => deal.contents.filter((c) => c.image);
const count = computed(() => lines.value.reduce((n, l) => n + l.quantity, 0));
function add(line, quantity) {
    addLine(lines.value, line, quantity);
    choosing.value = null;
    toast(`${line.name} added`);
}
async function showCart() {
    open.value = true;
    // Opening hours and night charges may have changed since the page was opened.
    menu.reload();
}
function placed(order) {
    lines.value = [];
    open.value = false;
    localStorage.setItem('last-order', order.token);
    lastOrder.value = order.token;
    go(`/order/${order.token}`);
}
</script>
<template>
    <div class="min-h-dvh pb-24">
        <header class="bg-mango">
            <div class="mx-auto flex max-w-5xl items-center gap-x-4 px-4 py-3 sm:gap-x-8">
                <a href="/" class="shrink-0" @click.prevent="go('/')"><img src="/logo.svg" width="500" height="300" class="h-20 w-auto sm:h-40" :alt="shop?.name ?? 'Watan Cafe'" /></a>
                <div v-if="shop" class="min-w-0 flex-1">
                    <h1 class="text-xl leading-tight sm:text-4xl">{{ token ? 'Your order' : 'Order for delivery or pickup' }}</h1>
                    <p class="text-sm leading-snug sm:text-base">{{ shop.address }}</p>
                    <p class="hidden font-semibold sm:block"><template v-for="(p, i) in phones" :key="p">{{ i ? ', ' : '' }}<a class="underline" :href="`tel:${p.replace(/\s/g, '')}`">{{ p }}</a></template></p>
                </div>
            </div>
            <div v-if="phones.length" class="flex flex-wrap gap-2 px-4 pb-3 sm:hidden"><a v-for="p in phones" :key="p" class="btn flex-1 !border-leaf-deep !bg-transparent !px-1 text-[0.9375rem] whitespace-nowrap" :href="`tel:${p.replace(/\s/g, '')}`" :aria-label="`Call ${p}`"><Icon name="phone" />{{ p }}</a></div>
        </header>

        <Track v-if="token" :key="token" :token="token" :phone="phones[0]" @menu="go('/')" />
        <template v-else>
            <div v-if="menu.error && !menu.data" class="mx-auto max-w-5xl p-6"><p>{{ menu.error }}</p><button class="btn mt-3" @click="menu.reload">Try again</button></div>
            <p v-else-if="!menu.data" class="p-16 text-center text-soft">Loading the menu</p>
            <template v-else>
                <p v-if="!shop.open" class="bg-leaf-deep px-4 py-3 text-center font-semibold text-white">{{ shop.enabled ? `We take online orders from ${clock(shop.opens)} to ${clock(shop.closes)}. You can look at the menu now.` : 'Online orders are paused. Please call us to order.' }}</p>
                <button v-if="lastOrder" class="w-full bg-mango-soft px-4 py-3 text-center font-semibold underline" @click="go(`/order/${lastOrder}`)">See your last order</button>
                <nav class="sticky top-0 z-20 border-b border-line bg-white" aria-label="Menu sections">
                    <div ref="bar" class="relative mx-auto flex max-w-5xl gap-1 overflow-x-auto px-3 py-2 [scrollbar-width:none] sm:flex-wrap lg:gap-0 [&::-webkit-scrollbar]:hidden"><a v-for="s in sections" :key="s.id" :href="`#${s.id}`" :aria-current="current === s.id ? 'true' : null" class="flex min-h-11 shrink-0 items-center rounded-lg px-3 font-semibold hover:bg-mango-soft aria-[current]:bg-mango lg:px-2" @click.prevent="jump(s.id)">{{ s.name }}</a></div>
                </nav>
                <main class="mx-auto max-w-5xl px-4">
                    <section v-for="s in sections" :id="s.id" :key="s.id" class="scroll-mt-16 pt-7 sm:scroll-mt-40 md:scroll-mt-28 lg:scroll-mt-16">
                        <h2 class="menu-tab -ml-4 inline-block bg-leaf py-1.5 pr-10 pl-4 text-xl text-white">{{ s.name }}</h2>
                        <div v-if="s.deals" class="mt-4 grid gap-3 sm:grid-cols-2 lg:grid-cols-3">
                            <button v-for="d in s.deals" :key="d.id" class="flex flex-col overflow-hidden rounded-2xl bg-leaf-deep text-left text-white" @click="choosing = d">
                                <img v-if="d.image" :src="d.image" alt="" loading="lazy" class="h-28 w-full object-cover sm:h-36" />
                                <span v-else-if="photos(d).length" class="flex h-28 w-full gap-0.5 sm:h-36"><img v-for="c in photos(d)" :key="c.name" :src="c.image" alt="" loading="lazy" class="h-full min-w-0 flex-1 object-cover" /></span>
                                <span class="flex w-full flex-1 flex-col gap-1.5 p-4 pt-3 sm:gap-3">
                                    <span class="flex items-center justify-between gap-2"><span class="sign text-2xl leading-none font-bold text-mango">{{ d.name }}</span><span class="price-tag bg-leaf px-5 py-1 font-bold whitespace-nowrap">{{ rs(d.price) }}</span></span>
                                    <span class="leading-snug sm:hidden">{{ d.contents.map((c) => `${c.quantity} ${c.name}`).join(', ') }}</span>
                                    <span class="hidden sm:block"><span v-for="c in d.contents" :key="c.name" class="block">{{ c.quantity }} {{ c.name }}</span></span>
                                </span>
                            </button>
                        </div>
                        <ul v-else class="mt-3 grid gap-x-10 sm:grid-cols-2">
                            <li v-for="p in s.products" :key="p.id" class="border-b border-line">
                                <button class="flex w-full items-center gap-3 py-3 text-left" @click="choosing = p">
                                    <img v-if="p.image" :src="p.image" alt="" loading="lazy" class="size-20 shrink-0 self-start rounded-xl object-cover sm:size-24 sm:self-center" />
                                    <span class="min-w-0 flex-1"><span class="flex items-start justify-between gap-2"><span class="text-lg leading-tight font-bold">{{ p.name }}</span><span class="btn btn-small shrink-0 !border-mango !bg-mango sm:hidden">Add</span></span><span v-if="p.description" class="block text-sm text-soft">{{ p.description }}</span>
                                        <span class="mt-1 flex flex-wrap gap-x-2 text-sm sm:gap-x-4 sm:text-base"><span v-for="v in p.variants" :key="v.id" class="min-w-25 whitespace-nowrap sm:min-w-0"><span v-if="v.name !== 'Regular' || p.variants.length > 1" class="mr-1 text-soft sm:mr-1.5">{{ v.name }}</span><span class="font-semibold">{{ rs(v.price) }}</span></span></span></span>
                                    <span class="btn btn-small hidden shrink-0 !border-mango !bg-mango sm:inline-flex">Add</span>
                                </button>
                            </li>
                        </ul>
                    </section>
                </main>
            </template>
            <button v-if="count && menu.data" class="fixed inset-x-3 bottom-[calc(0.75rem+env(safe-area-inset-bottom))] z-30 mx-auto flex min-h-14 max-w-xl items-center justify-between rounded-xl bg-leaf px-5 text-lg font-bold text-white shadow-lg" @click="showCart"><span>View cart ({{ count }})</span><span>{{ rs(totals(lines).total) }}</span></button>
        </template>

        <ItemChooser v-if="choosing" photo :item="choosing" action="Add to cart" :max="50" @close="choosing = null" @add="add" />
        <CartSheet v-if="open && menu.data" ref="cart" :lines="lines" :menu="menu.data" @close="open = false" @placed="placed" @refresh="menu.reload" />
        <div class="pointer-events-none fixed inset-x-0 top-3 z-50 flex flex-col items-center gap-2 px-4" role="status" aria-live="polite"><p v-for="t in toasts" :key="t.id" class="max-w-md rounded-lg px-4 py-3 font-semibold text-white shadow-lg" :class="t.kind === 'bad' ? 'bg-chilli' : 'bg-leaf-deep'">{{ t.message }}</p></div>
    </div>
</template>
