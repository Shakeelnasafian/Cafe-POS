import { defineStore } from 'pinia';
import { api, NetworkError, Notice } from '../lib/api';
import { toPayload, localBill } from '../lib/cart';
import { nextOfflineRef, salesStore } from '../lib/db';
import { explain } from '../lib/ui';
import { useAuth } from './auth';

/**
 * Every sale is written to the device first and removed only when the server confirms it.
 * The server recognises a repeated uuid, so sending again after an unclear failure is always safe.
 */
export const useQueue = defineStore('queue', {
    state: () => ({ sales: [], syncing: false, justSynced: 0 }),
    getters: {
        waiting: (s) => s.sales.filter((x) => x.state === 'waiting'),
        rejected: (s) => s.sales.filter((x) => x.state === 'rejected'),
    },
    actions: {
        async load() {
            for (const record of await salesStore.all()) {
                // The app closed before the answer came. The sale may or may not have arrived; send it again.
                if (record.state === 'sending' && Date.now() - record.queued_at > 30000) await this.makeOffline(record);
            }
            await this.refresh();
        },
        async refresh() {
            this.sales = await salesStore.all();
        },

        /** Record a sale. Returns { sale, offline, warnings }; throws when the server refuses it. */
        async submit(lines, details) {
            const user = useAuth().user;
            const payload = toPayload(lines, details, user);
            const plainLines = JSON.parse(JSON.stringify(lines));
            const record = {
                uuid: payload.uuid, payload, state: 'sending', queued_at: Date.now(), error: null,
                bill: localBill(plainLines, payload, null, user),
            };
            try {
                await salesStore.put(record);
            } catch (error) {
                console.error(error);
                throw new Notice('This sale was NOT saved, because this device could not store it. The bill is still here. Refresh the page, then take payment again.');
            }

            try {
                const { data, warnings } = await api.post('/sales', payload, { timeout: useAuth().online ? 8000 : 2500 });
                await salesStore.remove(payload.uuid);
                return { sale: data, offline: false, warnings };
            } catch (error) {
                // Refused with a reason the cashier can fix. Anything else is kept on the device.
                if ([403, 409, 422].includes(error.status)) {
                    await salesStore.remove(payload.uuid);
                    if (error.status === 409) throw error;
                    const short = error.body?.errors?.stock;
                    throw new Notice(short
                        ? `This sale was NOT saved: the stock record is too low. If you do have these, update the count on the Inventory page or ask the manager to. Then press Complete sale again.\n${short.map((item) => `• ${item}`).join('\n')}`
                        : `${error.message} The sale was not saved.`);
                }
                try {
                    await this.makeOffline(record);
                    await this.refresh();
                } catch (problem) {
                    // The first copy is still stored under the same uuid and is sent when the app opens again.
                    console.error(problem);
                    throw new Notice('This sale is kept on this device but not confirmed yet. Do not enter it again. Clear the bill, refresh the page and look for it on the Sales page.');
                }
                return { sale: record.bill, offline: true, warnings: [] };
            }
        },

        async makeOffline(record) {
            const ref = await nextOfflineRef();
            record.payload = { ...record.payload, offline: true, offline_ref: ref };
            record.bill = { ...record.bill, offline_ref: ref };
            record.state = 'waiting';
            await salesStore.put(record);
        },

        async retry(uuid) {
            const record = (await salesStore.all()).find((s) => s.uuid === uuid);
            if (record) await salesStore.put({ ...record, state: 'waiting', error: null });
            await this.sync();
        },

        async sync() {
            const auth = useAuth();
            if (!auth.user || !auth.can('sales.create')) return;
            // One tab at a time; harmless without lock support because the server ignores repeats.
            if (navigator.locks) return navigator.locks.request('sale-sync', { ifAvailable: true }, (lock) => lock && this.sendWaiting());
            return this.sendWaiting();
        },

        async sendWaiting() {
            if (this.syncing) return;
            this.syncing = true;
            let sent = 0;
            try {
                await this.load();
                for (const record of this.waiting.map((r) => JSON.parse(JSON.stringify(r)))) {
                    try {
                        await api.post('/sales', record.payload);
                        await salesStore.remove(record.uuid);
                        sent++;
                    } catch (error) {
                        if (error instanceof NetworkError || error.status === 401 || error.status === 429) break;
                        // Refused or crashed: keep it, show why, and carry on with the others.
                        await salesStore.put({ ...record, state: error.status >= 500 ? 'waiting' : 'rejected', error: explain(error) });
                    }
                }
            } finally {
                await this.refresh();
                this.syncing = false;
                if (sent) this.justSynced = sent;
            }
        },
    },
});
