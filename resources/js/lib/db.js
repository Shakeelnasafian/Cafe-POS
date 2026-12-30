import { openDB } from 'idb';

/** Storage on the device. `sales` holds every sale the server has not confirmed yet. */
const db = openDB('cafe-pos', 1, {
    upgrade(database) {
        database.createObjectStore('sales', { keyPath: 'uuid' });
        database.createObjectStore('kv');
    },
});

export const kv = {
    get: async (key) => (await db).get('kv', key),
    set: async (key, value) => (await db).put('kv', value, key),
};

export const salesStore = {
    all: async () => (await (await db).getAll('sales')).sort((a, b) => a.queued_at - b.queued_at),
    put: async (record) => (await db).put('sales', record),
    remove: async (uuid) => (await db).delete('sales', uuid),
};

/** A bill number this device can give out alone, e.g. K7Q-0012. */
export async function nextOfflineRef() {
    const tx = (await db).transaction('kv', 'readwrite');
    const letters = 'ABCDEFGHJKLMNPQRSTUVWXYZ23456789';
    const saved = (await tx.store.get('device')) ?? {
        code: Array.from(crypto.getRandomValues(new Uint8Array(4)), (n) => letters[n % letters.length]).join(''),
        count: 0,
    };
    saved.count++;
    await tx.store.put(saved, 'device');
    await tx.done;
    return `${saved.code}-${String(saved.count).padStart(4, '0')}`;
}
