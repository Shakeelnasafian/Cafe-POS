import { defineStore } from 'pinia';
import { api } from '../lib/api';
import { kv } from '../lib/db';

/** The menu, kept on the device so selling works without internet. */
export const useCatalog = defineStore('catalog', {
    state: () => ({ data: null, loading: false }),
    getters: {
        settings: (s) => s.data?.settings ?? {},
    },
    actions: {
        async load() {
            if (!this.data) this.data = (await kv.get('catalog')) ?? null;
            await this.refresh().catch((error) => {
                if (!this.data) throw error;
            });
        },
        async refresh() {
            this.loading = true;
            try {
                this.data = await api.get('/catalog');
                await kv.set('catalog', JSON.parse(JSON.stringify(this.data)));
                this.keepPictures();
            } finally {
                this.loading = false;
            }
        },
        async keepPictures() {
            if (!('caches' in window)) return;
            const cache = await caches.open('pictures');
            const urls = [...this.data.products, ...this.data.deals].map((x) => x.image).filter(Boolean);
            for (const url of urls) {
                if (!(await cache.match(url))) await cache.add(url).catch(() => {});
            }
        },
    },
});
