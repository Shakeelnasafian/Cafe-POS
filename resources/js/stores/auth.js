import { defineStore } from 'pinia';
import { api, setToken, hasToken } from '../lib/api';

const saved = () => {
    try {
        return hasToken() ? JSON.parse(localStorage.getItem('user')) : null;
    } catch {
        return null;
    }
};

export const useAuth = defineStore('auth', {
    // The last signed-in user is kept so the till opens without internet.
    state: () => ({ user: saved(), online: true }),
    actions: {
        can(ability) {
            return !ability || !!this.user?.abilities.includes(ability);
        },
        remember(user) {
            this.user = user;
            user ? localStorage.setItem('user', JSON.stringify(user)) : localStorage.removeItem('user');
        },
        async login(username, password) {
            const { token, user } = await api.post('/login', { username, password, device_name: navigator.userAgent.slice(0, 100) });
            setToken(token);
            this.remember(user);
        },
        async refresh() {
            if (!hasToken()) return this.remember(null);
            try {
                this.remember((await api.get('/me')).user);
            } catch {
                // Offline keeps the saved user; an expired session is handled by forget().
            }
        },
        forget() {
            setToken(null);
            this.remember(null);
        },
        async logout() {
            await api.post('/logout').catch(() => {});
            this.forget();
        },
    },
});
