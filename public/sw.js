// Serves the saved app when there is no internet. resources/js/lib/offline.js fills the caches.
self.addEventListener('install', () => self.skipWaiting());
self.addEventListener('activate', (event) => event.waitUntil(self.clients.claim()));

const fromCacheFirst = async (request) => (await caches.match(request)) || fetch(request);

async function page(request) {
    const saved = await caches.match('/staff');
    try {
        // On a very slow line, open the saved app rather than wait.
        return await fetch(request, saved ? { signal: AbortSignal.timeout(4000) } : {});
    } catch (error) {
        if (saved) return saved;
        throw error;
    }
}

self.addEventListener('fetch', (event) => {
    const url = new URL(event.request.url);
    if (event.request.method !== 'GET' || url.origin !== location.origin || url.pathname.startsWith('/api/')) return;
    if (event.request.mode === 'navigate') {
        // Customers' pages always come from the server.
        if (/^\/staff(\/|$)/.test(url.pathname)) event.respondWith(page(event.request));
    } else if (/^\/(build|photos|storage\/menu)\/|^\/(icon-|logo|manifest)/.test(url.pathname) && url.pathname !== '/build/manifest.json') event.respondWith(fromCacheFirst(event.request));
});
