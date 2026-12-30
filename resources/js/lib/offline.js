/**
 * Keep the app itself on the device. Files are saved before the page that needs them,
 * so an interrupted update never leaves a page without its scripts.
 */
export async function keepAppOffline() {
    if (!import.meta.env.PROD || !('serviceWorker' in navigator)) return;
    try {
        await navigator.serviceWorker.register('/sw.js');
        // Ask the browser not to clear unsent sales when space is low.
        navigator.storage?.persist?.();

        const [page, manifest] = await Promise.all([fetch('/staff', { cache: 'no-cache' }), fetch('/build/manifest.json', { cache: 'no-cache' })]);
        if (!page.ok || !manifest.ok) return;
        const files = new Set(['/build/manifest.json', '/manifest.webmanifest', '/icon-192.png', '/logo.svg', '/logo-bill.png']);
        for (const entry of Object.values(await manifest.json())) {
            [entry.file, ...(entry.css ?? []), ...(entry.assets ?? [])].forEach((f) => files.add(`/build/${f}`));
        }
        const cache = await caches.open('app');
        for (const file of files) {
            if (!(await cache.match(file))) await cache.add(file);
        }
        await cache.put('/staff', page);
        for (const request of await cache.keys()) {
            const path = new URL(request.url).pathname;
            if (path !== '/staff' && !files.has(path)) await cache.delete(request);
        }
    } catch {
        // No connection right now; the copy already on the device stays.
    }
}
