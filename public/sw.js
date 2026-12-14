// Service worker mínimo: el cliente puede enseñar su QR aunque no haya cobertura en el local.
//  - /card y /: red primero; si no hay red, la última tarjeta guardada.
//  - /assets/*: ya llevan ?v=<fecha>, así que se sirven de la caché.
// La copia de la tarjeta se borra al cerrar sesión o borrar la cuenta (app.js).
const CARD_CACHE = 'cafepunto-card-v1';
const ASSET_CACHE = 'cafepunto-assets-v1';

self.addEventListener('install', () => self.skipWaiting());
self.addEventListener('activate', (event) => event.waitUntil(self.clients.claim()));

self.addEventListener('fetch', (event) => {
    const req = event.request;
    const url = new URL(req.url);
    if (req.method !== 'GET' || url.origin !== self.location.origin) return;

    if (req.mode === 'navigate' && (url.pathname === '/card' || url.pathname === '/')) {
        event.respondWith((async () => {
            try {
                const res = await fetch(req);
                // Solo la tarjeta de verdad (no redirecciones a /login ni errores).
                if (res.ok && new URL(res.url).pathname === '/card') {
                    (await caches.open(CARD_CACHE)).put('/card', res.clone());
                }
                return res;
            } catch {
                return (await caches.match('/card', { cacheName: CARD_CACHE })) || Response.error();
            }
        })());
        return;
    }

    if (url.pathname.startsWith('/assets/')) {
        event.respondWith((async () => {
            const cache = await caches.open(ASSET_CACHE);
            const hit = await cache.match(req);
            if (hit) return hit;
            const res = await fetch(req);
            if (res.ok) cache.put(req, res.clone());
            return res;
        })());
    }
});
