/*
 * Service worker (hand written, no Workbox, no build step).
 *
 * Requests and strategies
 *   personal and payment pages (deny-list)       network only, never stored
 *   pages (HTML navigations)                     network first with navigation preload,
 *                                                then the cached copy, then the offline page
 *   versioned assets (/build/assets/name-Hash.css) cache first (content never changes)
 *   CSS, JS, sprite, manifest (unversioned)      network first, cached copy when offline
 *   images                                       cache first, refreshed in the background
 *   other origins, non-GET, Livewire requests    not handled (browser default)
 *
 * Header contract with Laravel: a page is stored for offline use ONLY when
 * the server opts in with "Cache-Control: public" (cache.headers middleware:
 * public;max_age=0;etag). Laravel's default "no-cache, private" is never
 * stored, so a forgotten route cannot leak a personal page. Pages with a
 * query string (search, filters, tracking links) and redirected responses are
 * never stored either (?source=pwa, the app's own marker, is dropped from
 * the key first). Logout answers with Clear-Site-Data: "cache" (not
 * "storage": that would also forget the cookie choice and the worker).
 *
 * Updates: a new worker installs and waits. The page shows "Yeni sürüm hazır";
 * "Yenile" posts {type: 'SKIP_WAITING'}, the worker activates and the page
 * reloads once (js/enhance.js). `php artisan pwa:build` (run after
 * `vite build`) writes public/sw.js from this template: VERSION from a hash
 * of this file and the precached files, the precache list from the Vite
 * manifest and NETWORK_ONLY from the private routes.
 */
const VERSION = 'c59eaa3e07';
const PRECACHE = `precache-${VERSION}`;
const PAGES = `pages-${VERSION}`;
const ASSETS = `assets-${VERSION}`;
const IMAGES = `images-${VERSION}`;
const PAGE_LIMIT = 40;
const ASSET_LIMIT = 40;
const IMAGE_LIMIT = 80;

// One offline page per language: the other languages live under /<code>/…, Turkish answers everything else.
const OFFLINE_URL = '/cevrimdisi/';
const OFFLINE_URLS = {};
const PRECACHE_URLS = [
  '/cevrimdisi/',
  '/build/assets/storefront-OB2A2etN.css',
  '/build/assets/storefront-Duj6duzT.js',
  '/js/offline.js',
  '/assets/icons.svg',
  '/assets/flags.svg',
  '/assets/icons/icon.svg',
  '/assets/icons/icon-192.png',
  '/manifest.webmanifest',
];

// Second safety net: personal or payment pages are never stored, even if a
// response says public by mistake (the private routes, Turkish and English).
const NETWORK_ONLY = [
  /* routes:start (php artisan pwa:build writes this from the private routes) */
  /^\/(e\-posta\-tercihleri|e\-posta\-baglantisi|koku\-bulucu\/sonuc|hesap\-etkinlestir|sifremi\-unuttum|e\-posta\-dogrula|hediye\-kartiniz|siparis\-takip|sifre\-yenile|bulten\/onay|karsilastir|degerlendir|hediye\-fisi|memnuniyet|favoriler|asistan|hesabim|arama|sepet|odeme|giris|kayit|bilet)(\/|$)/,
  /* routes:end */
  // Logout and the Livewire endpoint have no page of their own.
  /^\/(en\/)?(cikis|logout)(\/|$)/,
  /^\/livewire/,
];
const VERSIONED = /^\/build\/assets\/.+-[A-Za-z0-9_-]{8}\.(css|js|svg|woff2)$/;

self.addEventListener('install', (event) => {
  event.waitUntil(
    caches.open(PRECACHE).then((cache) => cache.addAll(PRECACHE_URLS.map((url) => new Request(url, { cache: 'reload' }))))
  );
  // The new worker waits; the page decides when to switch (SKIP_WAITING).
});

self.addEventListener('activate', (event) => {
  event.waitUntil((async () => {
    const keep = [PRECACHE, PAGES, ASSETS, IMAGES];
    const keys = await caches.keys();
    await Promise.all(keys.filter((key) => !keep.includes(key)).map((key) => caches.delete(key)));
    if (self.registration.navigationPreload) await self.registration.navigationPreload.enable();
    await self.clients.claim();
  })());
});

self.addEventListener('message', (event) => {
  if (event.data && event.data.type === 'SKIP_WAITING') self.skipWaiting();
});

self.addEventListener('fetch', (event) => {
  const { request } = event;
  if (request.method !== 'GET') return;
  const url = new URL(request.url);
  if (url.origin !== self.location.origin) return;
  if (NETWORK_ONLY.some((pattern) => pattern.test(url.pathname))) {
    if (request.mode === 'navigate') event.respondWith(networkOnlyPage(event));
    return;
  }
  if (request.mode === 'navigate') {
    event.respondWith(page(event, url));
  } else if (request.destination === 'image') {
    event.respondWith(image(event));
  } else if (VERSIONED.test(url.pathname)) {
    event.respondWith(cacheFirst(event, ASSETS));
  } else if (['style', 'script', 'manifest', 'font'].includes(request.destination) || url.pathname.endsWith('.svg')) {
    event.respondWith(networkFirst(event, ASSETS));
  }
});

// Web push (docs/30-operations/60-web-push.md): the message is a JSON
// {title, body, url, tag}. One with the same tag replaces the older one.
self.addEventListener('push', (event) => {
  let message = {};
  try { message = event.data ? event.data.json() : {}; } catch { /* not ours: the empty message below */ }
  // A push must show something (userVisibleOnly): an empty one gets a plain title.
  const title = message.title || (message.lang === 'tr' ? 'Bildirim' : 'Notification');
  event.waitUntil(self.registration.showNotification(title, {
    body: message.body || '',
    tag: message.tag || undefined,
    icon: '/assets/icons/icon-192.png',
    lang: message.lang || 'tr',
    data: { url: message.url || '/' },
  }));
});

// The shop's own page only; a tab already on it comes forward.
self.addEventListener('notificationclick', (event) => {
  event.notification.close();
  const url = new URL(event.notification.data?.url || '/', self.location.origin);
  if (url.origin !== self.location.origin) return;
  event.waitUntil((async () => {
    const windows = await self.clients.matchAll({ type: 'window', includeUncontrolled: true });
    const open = windows.find((client) => client.url.split('#')[0] === url.href.split('#')[0]);
    await (open ? open.focus() : self.clients.openWindow(url.href));
  })());
});

async function preloaded(event) {
  try {
    const response = await event.preloadResponse;
    if (response) return response;
  } catch { /* preload failed: fetch normally */ }
  return fetch(event.request);
}

// Only pages the server marked public, without a query string.
function storable(response, url) {
  const cacheControl = response.headers.get('Cache-Control') || '';
  return response.ok
    && response.type === 'basic'
    && !response.redirected
    && !url.search
    && /\bpublic\b/.test(cacheControl)
    && !/\b(private|no-store)\b/.test(cacheControl);
}

// Stores a copy after the response has gone to the page (never delays it).
function storeLater(event, cacheName, request, response, limit) {
  const copy = response.clone();
  event.waitUntil(
    caches.open(cacheName)
      .then((cache) => cache.put(request, copy))
      .then(() => trim(cacheName, limit))
      .catch(() => { /* quota or a body error: skip this copy */ })
  );
}

// The offline page prints the shop's phone and hours: once a day, while
// pages load, its copy is taken again, so a change in the panel reaches the
// phone without a new version. Only a page made with this worker's own CSS
// and script is kept: after a deploy the new worker brings the new ones.
const OFFLINE_AGE = 24 * 60 * 60 * 1000;
let offlineChecked = 0;
async function refreshOffline(request) {
  if (Date.now() - offlineChecked < 60 * 60 * 1000) return;
  offlineChecked = Date.now();
  const url = offlineUrl(request);
  const cache = await caches.open(PRECACHE);
  const stored = await cache.match(url);
  if (stored && Date.now() - Date.parse(stored.headers.get('Date') || 0) < OFFLINE_AGE) return;
  const response = await fetch(url, { cache: 'no-store' });
  if (!response.ok || response.redirected) return;
  const html = await response.clone().text();
  if (PRECACHE_URLS.filter((file) => file.startsWith('/build/')).every((file) => html.includes(file))) await cache.put(url, response);
}

// Personal pages: never stored. Offline: the offline page, not a stale copy.
async function networkOnlyPage(event) {
  try {
    return await preloaded(event);
  } catch {
    return (await caches.match(offlineUrl(event.request))) || Response.error();
  }
}

function offlineUrl(request) {
  const path = new URL(request.url).pathname;
  return OFFLINE_URLS[path.split('/')[1]] || OFFLINE_URL;
}

// The app's start URL and shortcuts carry ?source=pwa (analytics): the
// page is stored and found under its address without it, so the installed
// app opens the stored home page offline.
function pageKey(url) {
  const key = new URL(url);
  key.searchParams.delete('source');
  return key;
}

async function page(event, url) {
  const key = pageKey(url);
  try {
    const response = await preloaded(event);
    if (storable(response, key)) storeLater(event, PAGES, key.href, response, PAGE_LIMIT);
    event.waitUntil(refreshOffline(event.request).catch(() => { /* the copy at hand stays */ }));
    return response;
  } catch {
    const cache = await caches.open(PAGES);
    return (await cache.match(key.href)) || (await caches.match(offlineUrl(event.request))) || Response.error();
  }
}

async function networkFirst(event, cacheName) {
  try {
    const response = await fetch(event.request);
    if (response.ok) storeLater(event, cacheName, event.request, response, ASSET_LIMIT);
    return response;
  } catch {
    return (await caches.match(event.request)) || Response.error();
  }
}

async function cacheFirst(event, cacheName) {
  const cached = await caches.match(event.request);
  if (cached) return cached;
  // Offline and not stored: a plain network error, not an unhandled rejection.
  const response = await fetch(event.request).catch(() => Response.error());
  if (response.ok) storeLater(event, cacheName, event.request, response, ASSET_LIMIT);
  return response;
}

async function image(event) {
  const cache = await caches.open(IMAGES);
  const cached = await cache.match(event.request);
  const refresh = fetch(event.request).then((response) => {
    if (response.ok) storeLater(event, IMAGES, event.request, response, IMAGE_LIMIT);
    return response;
  });
  if (cached) {
    event.waitUntil(refresh.catch(() => {}));
    return cached;
  }
  return refresh.catch(() => Response.error());
}

// Keep a cache under its limit by removing the oldest entries.
async function trim(cacheName, limit) {
  const cache = await caches.open(cacheName);
  const keys = await cache.keys();
  for (let i = 0; i < keys.length - limit; i++) await cache.delete(keys[i]);
}
