/*
 * Service worker : garde uniquement la page hors connexion et ce qu'elle
 * affiche (style, scripts, logo). Aucune autre page de Belsign n'est gardee
 * ni modifiee.
 */
'use strict';

const PAGE = '/app/hors-connexion.php';
const PREFIX = 'belsign-hors-connexion-';

self.addEventListener('install', () => self.skipWaiting());
self.addEventListener('activate', (event) => event.waitUntil(self.clients.claim()));

// La page envoie la liste de ses fichiers. Tout ou rien : l'ancienne copie
// n'est retiree qu'une fois la nouvelle complete.
self.addEventListener('message', (event) => {
    if (!event.data || event.data.type !== 'keep') { return; }
    event.waitUntil((async () => {
        const name = PREFIX + Date.now();
        try {
            const cache = await caches.open(name);
            await cache.addAll([PAGE, ...event.data.files].map((url) => new Request(url, { cache: 'reload', credentials: 'same-origin' })));
            const old = (await caches.keys()).filter((key) => key.startsWith(PREFIX) && key !== name);
            await Promise.all(old.map((key) => caches.delete(key)));
            event.ports[0].postMessage({ ok: true });
        } catch (error) {
            await caches.delete(name);
            event.ports[0].postMessage({ ok: false });
        }
    })());
});

async function page(request) {
    const kept = await caches.match(PAGE);
    if (!kept) { return fetch(request); }
    // Reseau present mais trop lent : la copie prend le relais.
    const controller = new AbortController();
    const timer = setTimeout(() => controller.abort(), 4000);
    try {
        const fresh = await fetch(PAGE + new URL(request.url).search, { credentials: 'same-origin', cache: 'no-store', signal: controller.signal });
        return fresh.ok ? fresh : kept;
    } catch (error) {
        return kept;
    } finally {
        clearTimeout(timer);
    }
}

self.addEventListener('fetch', (event) => {
    const url = new URL(event.request.url);
    if (event.request.method !== 'GET' || url.origin !== self.location.origin) { return; }
    if (event.request.mode === 'navigate') {
        if (url.pathname === PAGE) { event.respondWith(page(event.request)); }
        return;
    }
    // Fichiers a version dans l'adresse (?v=) : la copie est toujours exacte.
    if (url.searchParams.has('v') && (url.pathname.startsWith('/assets/') || url.pathname === '/brand.php')) {
        event.respondWith(caches.match(event.request).then((kept) => kept || fetch(event.request)));
    }
});
