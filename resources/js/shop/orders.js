import { onMounted, onUnmounted, reactive } from 'vue';
import { api } from '../lib/api';
import { explain } from '../lib/ui';

const DONE = ['completed', 'rejected', 'cancelled'];
export const isActive = (order) => !DONE.includes(order.status);

/** The steps of an order, each with the time it was reached. */
export const stepsOf = (o) => (o.type === 'pickup'
    ? [['new', 'Order sent', o.created_at], ['accepted', 'Being prepared', o.accepted_at], ['ready', 'Ready to pick up', o.sent_at], ['completed', 'Picked up', o.finished_at]]
    : [['new', 'Order sent', o.created_at], ['accepted', 'Being prepared', o.accepted_at], ['on_the_way', 'On the way', o.sent_at], ['completed', 'Delivered', o.finished_at]]);

export const statusText = (o) => ({ new: 'Waiting for the cafe to confirm', rejected: 'Not accepted', cancelled: 'Cancelled' })[o.status] ?? stepsOf(o).find(([key]) => key === o.status)[1];

const MOST = 30; // the server's limit for one request
function readTokens() {
    try {
        const saved = JSON.parse(localStorage.getItem('shop-orders'));
        if (Array.isArray(saved)) return saved;
    } catch { /* start again */ }
    // Before there was a list, only the last order was kept.
    return [localStorage.getItem('last-order')].filter(Boolean);
}

/** The orders made on this phone. Customers have no login, so the phone keeps the private link of each order. */
export function useOrders() {
    const state = reactive({ tokens: readTokens(), list: [], loading: false, loaded: false, error: null });
    state.reload = async () => {
        const asked = [...state.tokens];
        if (!asked.length) return (state.loaded = true);
        state.loading = true;
        try {
            const { data } = await api.post('/shop/orders/mine', { tokens: asked });
            // Keep an order that was added while this answer was on its way.
            state.list = [...state.list.filter((o) => !asked.includes(o.token)), ...data];
            state.error = null;
            state.loaded = true;
        } catch (error) {
            state.error = explain(error);
        } finally {
            state.loading = false;
        }
    };
    state.remember = (order) => {
        state.tokens = [order.token, ...state.tokens.filter((t) => t !== order.token)].slice(0, MOST);
        state.list = [order, ...state.list.filter((o) => o.token !== order.token)].sort((a, b) => b.created_at.localeCompare(a.created_at));
        localStorage.setItem('shop-orders', JSON.stringify(state.tokens));
    };
    const refresh = () => document.visibilityState === 'visible' && state.list.some(isActive) && state.reload();
    let timer;
    onMounted(() => {
        state.reload();
        timer = setInterval(refresh, 30000);
        document.addEventListener('visibilitychange', refresh);
    });
    onUnmounted(() => {
        clearInterval(timer);
        document.removeEventListener('visibilitychange', refresh);
    });
    return state;
}
