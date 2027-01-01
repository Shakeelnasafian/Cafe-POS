<script setup>
import { computed, nextTick, onMounted, onUnmounted, ref, watch } from 'vue';
import Icon from '../components/Icon.vue';
import ItemChooser from '../components/ItemChooser.vue';
import Toasts from '../components/Toasts.vue';
import { api } from '../lib/api';
import { addLine, lineKey, readCart, reprice, totals } from '../lib/cart';
import { counted, rs } from '../lib/format';
import { toast, useLoad } from '../lib/ui';
import CartPage from './CartPage.vue';
import CheckoutPage from './CheckoutPage.vue';
import MegaMenu from './MegaMenu.vue';
import { clock, itemOf, photosOf, telLink } from './menu';
import OrdersPage from './OrdersPage.vue';
import { isActive, statusText, useOrders } from './orders';
import Track from './Track.vue';
import WhatsAppButton from './WhatsAppButton.vue';

// The pages: menu, cart, checkout, the customer's orders, and one order.
const readPage = () => {
    const [, name, token] = location.pathname.split('/');
    return name === 'order' && token ? { name, token } : { name: ['cart', 'checkout', 'orders'].includes(name) ? name : 'menu' };
};
const page = ref(readPage());
// The browser would restore the position before the page is drawn, so it is done here.
history.scrollRestoration = 'manual';
let menuScroll = 0;
async function show(top = 0) {
    page.value = readPage();
    await nextTick();
    window.scrollTo({ top, behavior: 'instant' });
}
function go(path, replace = false) {
    if (page.value.name === 'menu') menuScroll = window.scrollY;
    // An open sheet has its own step in the history, which the new page takes over.
    history[replace || history.state?.sheet ? 'replaceState' : 'pushState'](null, '', path);
    choosing.value = null;
    open.value = false;
    // Going back to the menu continues where the customer was.
    return show(path === '/' ? menuScroll : 0);
}

const lines = ref(readCart('shop-cart'));
watch(lines, (v) => localStorage.setItem('shop-cart', JSON.stringify(v)), { deep: true });
const orders = useOrders();
const activeOrder = computed(() => orders.list.find(isActive));

// The server writes the menu into the page, so the first time there is nothing to wait for.
let ready = document.getElementById('shop-data')?.textContent;
const menu = useLoad(async () => {
    const data = ready ? JSON.parse(ready) : await api.get('/shop');
    ready = null;
    const gone = reprice(lines.value, data);
    lines.value.forEach((l) => (l.quantity = Math.min(l.quantity, data.shop.max_each)));
    if (gone.length) toast(`No longer on the menu, so taken out of your cart: ${gone.join(', ')}`, 'bad');
    return data;
});
const shop = computed(() => menu.data?.shop);
const phones = computed(() => (shop.value?.phone ?? '').split(',').map((p) => p.trim()).filter(Boolean));
const sections = computed(() => {
    if (!menu.data) return [];
    const { deals, categories, products } = menu.data;
    return [
        ...(deals.length ? [{ id: 'deals', name: 'Deals', isDeals: true, items: deals.map((d) => ({ ...d, type: 'deal' })) }] : []),
        ...categories.map((c) => ({ id: `c${c.id}`, name: c.name, items: products.filter((p) => p.category_id === c.id).map((p) => ({ ...p, type: 'product' })) })).filter((s) => s.items.length),
    ];
});
const hours = computed(() => (shop.value.opens === shop.value.closes ? 'Open all day' : `Open ${clock(shop.value.opens)} to ${clock(shop.value.closes)}`));

const choosing = ref(null);
// The line in the cart that is being changed, if any.
const editing = ref(null);
watch(choosing, (now) => now || (editing.value = null));
function edit(line) {
    editing.value = line;
    choosing.value = { ...itemOf(line, menu.data), type: line.type };
}
// The full menu. Its button is in the bar on top on phones, and beside the names of the sections on wide screens.
const open = ref(false);
const wideScreen = matchMedia('(width >= 64rem)');
const wide = ref(wideScreen.matches);
const measure = () => (wide.value = wideScreen.matches);
onMounted(() => wideScreen.addEventListener('change', measure));
onUnmounted(() => wideScreen.removeEventListener('change', measure));
const hasMenu = computed(() => sections.value.length > 0 && page.value.name !== 'checkout');
const checkout = ref(null);
const menuButton = ref(null);
function closeMenu() {
    open.value = false;
    menuButton.value?.focus();
}
// The phone's back button closes an open sheet instead of leaving the menu.
const sheet = computed(() => !!choosing.value || open.value);
watch(sheet, (now) => {
    if (now) history.pushState({ sheet: true }, '');
    else if (history.state?.sheet) history.back();
});
function back() {
    // While an order is being sent the checkout has to stay, or the customer would not see the result.
    if (checkout.value?.busy) return history.pushState(null, '', '/checkout');
    choosing.value = null;
    open.value = false;
    const next = readPage();
    // Only a sheet closed.
    if (next.name === page.value.name && next.token === page.value.token) return;
    if (page.value.name === 'menu') menuScroll = window.scrollY;
    show(next.name === 'menu' ? menuScroll : 0);
}
onMounted(() => window.addEventListener('popstate', back));
onUnmounted(() => window.removeEventListener('popstate', back));

// Mark the section being read.
const bar = ref(null);
const current = ref(null);
function spy() {
    if (page.value.name !== 'menu') return;
    // Phones have no bar with sections, only the header.
    const line = Math.max(bar.value?.getBoundingClientRect().bottom ?? 0, 64) + 150;
    const passed = sections.value.filter((s) => document.getElementById(s.id)?.getBoundingClientRect().top <= line);
    const atEnd = window.scrollY > 0 && window.innerHeight + window.scrollY >= document.documentElement.scrollHeight - 2;
    current.value = (atEnd ? sections.value.at(-1) : passed.at(-1) ?? sections.value[0])?.id;
}
watch([sections, page], () => nextTick(spy));
// Keep the marked name in sight where the bar is too narrow for all of them.
watch(current, async () => {
    await nextTick();
    const mark = bar.value?.querySelector('[aria-current]');
    if (mark) bar.value.scrollTo({ left: mark.offsetLeft - bar.value.offsetLeft - 80 });
});
onMounted(() => window.addEventListener('scroll', spy, { passive: true }));
onUnmounted(() => window.removeEventListener('scroll', spy));
// Without adding a step to the back button for every section.
async function jump(id) {
    if (page.value.name !== 'menu') await go('/');
    else if (open.value) {
        open.value = false;
        // Closing the full menu takes its step out of the history, which must not move the page afterwards.
        await new Promise((done) => window.addEventListener('popstate', done, { once: true }));
        await nextTick();
    }
    document.getElementById(id).scrollIntoView();
}

const count = computed(() => lines.value.reduce((n, l) => n + l.quantity, 0));
const MOST_LINES = 30;
function add(line, quantity) {
    const old = editing.value;
    const others = lines.value.filter((l) => l !== old);
    const same = others.find((l) => l.key === lineKey(line));
    // The server refuses more than this, so say it here and not after the whole checkout.
    if ((same?.quantity ?? 0) + quantity > shop.value.max_each) return toast(`We take up to ${shop.value.max_each} of one item online. Please call us for a larger order.`, 'bad');
    if (!same && others.length >= MOST_LINES) return toast(`An online order can hold up to ${MOST_LINES} different items. Please call us for a larger order.`, 'bad');
    open.value = false;
    if (old) {
        lines.value = same ? others : lines.value.map((l) => (l === old ? { ...line, key: lineKey(line), quantity } : l));
        if (same) same.quantity += quantity;
    } else addLine(lines.value, line, quantity);
    choosing.value = null;
    const extras = line.extras.map((e) => e.name).join(' and ');
    toast(`${line.name}${extras ? ` with ${extras}` : ''} ${old ? 'changed' : 'is in your cart'}`);
}
// While an order is being sent the checkout has to stay.
const leave = (path) => (page.value.name === 'checkout' && checkout.value?.busy) || go(path);
// Opening hours and night charges may have changed since the page was opened.
watch(() => page.value.name, (name) => ['cart', 'checkout'].includes(name) && menu.reload());
function placed(order) {
    lines.value = [];
    orders.remember(order);
    go(`/order/${order.token}`, true);
}
const heading = computed(() => ({ order: 'Your order', orders: 'Your profile' })[page.value.name] ?? shop.value?.name ?? 'Watan Cafe');
watch([page, shop], () => {
    const name = shop.value?.name ?? 'Watan Cafe';
    document.title = { cart: `Your cart | ${name}`, checkout: `Checkout | ${name}`, orders: `Your orders | ${name}`, order: `Your order | ${name}` }[page.value.name] ?? `${name}: order online`;
}, { immediate: true });
</script>
<template>
    <div class="min-h-dvh" :class="['order', 'orders'].includes(page.name) && 'pb-32'">
        <header class="sticky top-0 z-40 bg-mango lg:static">
            <div class="mx-auto flex max-w-6xl items-center gap-2 px-3 py-2 sm:px-4 lg:gap-5">
                <a href="/" class="shrink-0" @click.prevent="leave('/')"><img src="/logo.svg" width="500" height="300" class="h-11 w-auto lg:h-16" :alt="shop?.name ?? 'Watan Cafe'" /></a>
                <div class="lg:min-w-0 lg:flex-1">
                    <h1 class="sr-only text-xl leading-tight lg:not-sr-only">{{ heading }}</h1>
                    <p v-if="shop" class="hidden truncate text-sm lg:block"><template v-if="shop.enabled"><strong>{{ hours }}</strong>. </template>{{ shop.address }}</p>
                </div>
                <p class="hidden text-right leading-snug font-semibold lg:block"><a v-for="p in phones" :key="p" class="block hover:underline" :href="telLink(p)">{{ p }}</a></p>
                <div class="flex flex-1 justify-center gap-1 min-[22rem]:gap-4 lg:flex-none lg:gap-5">
                    <a href="/cart" class="lg:order-last relative flex min-h-11 min-w-12 shrink-0 flex-col items-center justify-center rounded-lg text-xs font-semibold lg:flex-row lg:gap-2 lg:bg-leaf-deep lg:px-4 lg:text-base lg:text-white" :aria-label="`Cart, ${count} ${count === 1 ? 'item' : 'items'}`" @click.prevent="leave('/cart')"><Icon name="sell" />Cart<span v-if="count" class="absolute -top-0.5 right-0 grid h-5 min-w-5 place-items-center rounded-full bg-leaf px-1 text-xs font-bold text-white lg:static lg:h-6 lg:min-w-6 lg:bg-mango lg:text-sm lg:text-ink">{{ count }}</span></a>
                    <a href="/orders" class="relative flex min-h-11 min-w-12 shrink-0 flex-col items-center justify-center rounded-lg text-xs font-semibold lg:flex-row lg:gap-2 lg:px-3 lg:text-base lg:hover:underline" :aria-label="activeOrder ? 'Profile and orders, an order is in progress' : 'Profile and orders'" :aria-current="page.name === 'orders' ? 'page' : null" @click.prevent="leave('/orders')"><Icon name="person" />Profile<span v-if="activeOrder" class="absolute top-0 right-1.5 size-3 rounded-full border-2 border-mango bg-leaf lg:left-6 lg:right-auto"></span></a>
                </div>
                <button v-if="hasMenu && !wide" ref="menuButton" class="btn shrink-0 !border-leaf-deep !bg-leaf-deep !px-3 text-white" :aria-expanded="open" aria-controls="all-menu" @click="open = !open"><Icon :name="open ? 'close' : 'more'" />Menu</button>
            </div>
            <MegaMenu v-if="open && !wide" :sections="sections" :current="current" @close="closeMenu" @section="jump" @item="choosing = $event" />
        </header>
        <div v-if="shop && page.name === 'menu'" class="bg-mango-soft px-3 py-2 text-sm lg:hidden">
            <p><strong v-if="shop.open">{{ hours }}. </strong><a class="underline" :href="shop.map" target="_blank" rel="noopener">{{ shop.address }}</a></p>
            <p v-if="phones.length" class="flex flex-wrap items-center gap-x-4 font-semibold"><a v-for="p in phones" :key="p" class="inline-flex min-h-9 items-center gap-1.5" :href="telLink(p)"><Icon name="phone" class="!size-4" />{{ p }}</a></p>
        </div>
        <p v-if="shop && !shop.open && !['order', 'orders'].includes(page.name)" class="bg-leaf-deep px-4 py-3 text-center font-semibold text-white"><template v-if="shop.enabled">We take online orders from {{ clock(shop.opens) }} to {{ clock(shop.closes) }}. You can look at the menu now.</template><template v-else>Online orders are paused. Please call <template v-for="(p, i) in phones" :key="p">{{ i ? ' or ' : '' }}<a class="whitespace-nowrap underline" :href="telLink(p)">{{ p }}</a></template> to order.</template></p>
        <a v-if="activeOrder && page.name === 'menu'" :href="`/order/${activeOrder.token}`" class="block bg-mango-soft" @click.prevent="go(`/order/${activeOrder.token}`)"><span class="mx-auto flex min-h-14 max-w-6xl items-center gap-3 px-4 py-2"><Icon name="clock" /><span class="min-w-0 flex-1 leading-tight"><strong class="block">{{ statusText(activeOrder) }}</strong><span class="text-sm">Order {{ activeOrder.number }}</span></span><span class="font-semibold underline">Track order</span></span></a>
        <nav v-if="hasMenu && wide" class="sticky top-0 z-40 border-b border-line bg-white" aria-label="Menu">
            <div class="mx-auto flex max-w-6xl items-center gap-2 px-4 py-2">
                <button ref="menuButton" class="btn shrink-0 !border-leaf-deep !bg-leaf-deep !px-3 text-white" :aria-expanded="open" aria-controls="all-menu" @click="open = !open"><Icon :name="open ? 'close' : 'more'" />Menu</button>
                <div ref="bar" class="flex min-w-0 flex-1 overflow-x-auto [scrollbar-width:none] [&::-webkit-scrollbar]:hidden"><a v-for="s in sections" :key="s.id" :href="`/#${s.id}`" :aria-current="page.name === 'menu' && current === s.id ? 'true' : null" class="flex min-h-11 shrink-0 items-center rounded-lg px-2 font-semibold hover:bg-mango-soft aria-[current]:bg-mango" @click.prevent="jump(s.id)">{{ s.name }}</a></div>
                <button v-if="count && page.name === 'menu'" class="btn btn-main shrink-0 !px-3" @click="go('/cart')">View cart ({{ count }})<span>{{ rs(totals(lines).total) }}</span></button>
            </div>
            <MegaMenu v-if="open" :sections="sections" :current="current" @close="closeMenu" @section="jump" @item="choosing = $event" />
        </nav>

        <Track v-if="page.name === 'order'" :key="page.token" :token="page.token" :phone="phones[0]" :whatsapp="shop?.whatsapp" @menu="go('/')" @orders="go('/orders')" />
        <OrdersPage v-else-if="page.name === 'orders'" :orders="orders" @menu="go('/')" @open="go(`/order/${$event}`)" />
        <template v-else>
            <div v-if="menu.error && !menu.data" class="mx-auto max-w-6xl p-6"><p>{{ menu.error }}</p><button class="btn mt-3" @click="menu.reload">Try again</button></div>
            <p v-else-if="!menu.data" class="p-16 text-center text-soft">{{ page.name === 'menu' ? 'Loading the menu' : 'Loading' }}</p>
            <template v-else>
                <CartPage v-if="page.name === 'cart'" :lines="lines" :menu="menu.data" @menu="go('/')" @checkout="go('/checkout')" @edit="edit" />
                <CheckoutPage v-else-if="page.name === 'checkout' && lines.length" ref="checkout" :lines="lines" :menu="menu.data" :phones="phones" @cart="go('/cart')" @placed="placed" @refresh="menu.reload" />
                <CartPage v-else-if="page.name === 'checkout'" :lines="lines" :menu="menu.data" @menu="go('/')" />
                <main v-else class="mx-auto max-w-6xl px-4">
                    <section v-for="s in sections" :id="s.id" :key="s.id" class="scroll-mt-16 pt-7">
                        <h2 class="menu-tab -ml-4 inline-block bg-leaf py-1.5 pr-10 pl-4 text-xl text-white">{{ s.name }}</h2>
                        <div v-if="s.isDeals" class="mt-4 grid grid-cols-2 gap-3 lg:grid-cols-3">
                            <button v-for="d in s.items" :key="d.id" class="flex flex-col overflow-hidden rounded-2xl bg-leaf-deep text-left text-white" @click="choosing = d">
                                <span v-if="photosOf(d).length" class="flex h-20 w-full gap-0.5 bg-mango-soft sm:h-36"><img v-for="(src, i) in photosOf(d)" :key="i" :src="src" alt="" loading="lazy" class="h-full min-w-0 flex-1 object-cover" /></span>
                                <span class="flex w-full flex-1 flex-col gap-1.5 p-3 sm:gap-3 sm:p-4 sm:pt-3">
                                    <span class="flex flex-wrap items-center justify-between gap-x-2 gap-y-1.5"><span class="sign text-xl leading-none font-bold text-mango sm:text-2xl">{{ d.name }}</span><span class="sr-only">, </span><span class="price-tag -ml-1 bg-leaf px-4 py-0.5 font-bold whitespace-nowrap sm:ml-0 sm:px-5 sm:py-1">{{ rs(d.price) }}</span><span class="sr-only">, </span></span>
                                    <span class="text-sm leading-snug sm:hidden">{{ d.contents.map(counted).join(', ') }}</span>
                                    <span class="hidden sm:block"><span v-for="c in d.contents" :key="c.name" class="block">{{ counted(c) }}</span></span>
                                    <span class="btn mt-auto w-full !border-mango !bg-mango !px-2" aria-hidden="true"><Icon name="sell" />Add to cart</span>
                                </span>
                            </button>
                        </div>
                        <ul v-else class="mt-3 grid gap-x-10 sm:grid-cols-2">
                            <li v-for="p in s.items" :key="p.id" class="border-b border-line">
                                <button class="flex w-full items-center gap-3 py-3 text-left" @click="choosing = p">
                                    <img v-if="p.image" :src="p.image" alt="" loading="lazy" class="size-20 shrink-0 self-start rounded-xl bg-mango-soft object-cover sm:size-24 sm:self-center" />
                                    <span class="min-w-0 flex-1"><span class="flex items-start justify-between gap-2"><span class="text-lg leading-tight font-bold">{{ p.name }}</span><span class="sr-only">, </span><span aria-hidden="true" class="btn btn-small shrink-0 !gap-1.5 !border-mango !bg-mango lg:hidden"><Icon name="sell" class="!size-5" />Add</span></span><span v-if="p.description" class="block text-sm text-soft">{{ p.description }}</span>
                                        <span class="mt-1 flex flex-wrap gap-x-2 text-sm sm:gap-x-4 sm:text-base"><span v-for="v in p.variants" :key="v.id" class="min-w-25 whitespace-nowrap sm:min-w-0"><span v-if="v.name !== 'Regular' || p.variants.length > 1" class="mr-1 text-soft sm:mr-1.5">{{ v.name }}<span class="sr-only">&nbsp;</span></span><span class="font-semibold">{{ rs(v.price) }}</span><span class="sr-only">, </span></span></span></span>
                                    <span aria-hidden="true" class="btn btn-small hidden shrink-0 !border-mango !bg-mango lg:inline-flex"><Icon name="sell" class="!size-5" />Add to cart</span>
                                </button>
                            </li>
                        </ul>
                    </section>
                </main>
            </template>
            <button v-if="count && menu.data && page.name === 'menu'" class="fixed inset-x-3 bottom-[calc(0.75rem+env(safe-area-inset-bottom))] z-30 mx-auto flex min-h-14 max-w-xl items-center justify-between rounded-xl bg-leaf px-5 text-lg lg:hidden font-bold text-white shadow-lg" @click="go('/cart')"><span class="flex items-center gap-2"><Icon name="sell" />View cart ({{ count }})</span><span>{{ rs(totals(lines).total) }}</span></button>
            <footer v-if="shop" class="mt-12 bg-leaf-deep pt-6 pb-28 text-white lg:pb-10"><div class="mx-auto flex max-w-6xl flex-wrap justify-between gap-x-10 gap-y-4 px-4"><div><p class="sign text-xl font-bold text-mango">{{ shop.name }}</p><p>{{ shop.address }}</p></div><p class="flex flex-wrap gap-x-6"><a v-for="p in phones" :key="p" class="inline-flex min-h-11 items-center gap-2 font-semibold underline" :href="telLink(p)"><Icon name="phone" />{{ p }}</a></p></div></footer>
        </template>

        <WhatsAppButton v-if="shop?.whatsapp && page.name !== 'checkout'" :number="shop.whatsapp" :raised="count > 0 && ['menu', 'cart'].includes(page.name)" />
        <ItemChooser v-if="choosing" photo :item="choosing" :action="editing ? 'Save changes' : 'Add to cart'" :line="editing" :max="shop.max_each" @close="choosing = null" @add="add" />
        <Toasts class="inset-x-0 top-[4.25rem] bottom-auto lg:top-auto lg:bottom-6" />
    </div>
</template>
