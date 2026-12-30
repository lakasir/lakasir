const BUILD_ID = '{{ $buildId }}';
const STATIC_CACHE = 'app-static-' + BUILD_ID;
const RUNTIME_CACHE = 'app-runtime';
const PAGES_CACHE = 'app-pages';
const QRIS_CACHE = 'app-qris';
const PRECACHE = @json($precache);
const OFFLINE_URL = @json($offlineUrl);
const POS_URL = @json($posUrl);
const PAGE_URLS = @json($pageUrls);
const SUCCESS_PREFIX = @json($successPrefix);
const SUCCESS_SHELL = @json($successShell);
const SYNC_URL = @json($syncUrl);
const CASH_URL = @json($cashUrl);
const LOGOUT_URL = @json($logoutUrl);
const SCOPE = @json($scope);
const SCOPE_KEY = '/__app-offline-scope';
const WARM_KEY = '/__app-offline-warm';
const SYNC_TAG = 'app-offline-outbox';
const META_DB = 'lakasir-app-offline-meta';
const STATIC_DESTINATIONS = ['image', 'font', 'style', 'script', 'manifest'];
const NEVER_CACHE = ['/app/offline/ping', '/app/offline/snapshot', '/app/offline/sales', '/app/offline/cash-movements', '/app/sw.js'];

/*
 * Service worker of the mobile app, scoped to /app/ (the /member worker at
 * /serviceworker.js keeps scope / and its own behaviour).
 *
 * - Build assets: cache first (hashed names). Scripts, styles, fonts, images: stale
 *   while revalidate. Livewire updates, POSTs and the offline JSON endpoints: network only.
 * - Pages: network first. The cashier screens (PAGE_URLS: catalog, cart, payment, cash in / out, and every success page under one
 *   key, SUCCESS_SHELL: the browser renders the sale from IndexedDB) are kept for one session
 *   scope at a time and fetched once when the scope is set, so the cashier works offline even
 *   for a screen not opened yet; any other /app page offline falls back to the cached
 *   cashier, then to OFFLINE_URL. A page held under its own key (one success shell for every sale)
 *   is served as a fresh response: a cached response keeps the URL it was fetched from, and
 *   Livewire navigate would take that URL as a redirect (the success page would lose its sale).
 * - QRIS images: the page sends the QRIS image URLs of the snapshot (message 'qris'); they are
 *   fetched ahead of time into QRIS_CACHE (same origin or not) and served from it when the
 *   network fails, so QRIS payment works offline. URLs no longer in the snapshot are removed.
 * - Background Sync (SYNC_TAG): an open tab sends the queue itself; with no tab open the
 *   worker replays the outbox (sales and cash movements, oldest first) from IndexedDB with the
 *   same rules and requests as the page (resources/js/mobile/offline/outbox.js, inlined above).
 * - Update: a new worker installs only with its whole precache; the assets of the old build are
 *   removed after the cashier pages of the new build are stored, so offline support never has a gap.
 */

const keyOf = (url) => {
  const parsed = new URL(url, self.location.origin);
  return parsed.origin + parsed.pathname;
};

const isHtml = (response) => (response.headers.get('Content-Type') || '').includes('text/html');

const asRequested = async (response) => (response
  ? new Response(await response.blob(), { status: response.status, statusText: response.statusText, headers: response.headers })
  : undefined);

const precache = async (cache, url) => {
  try {
    const held = url.startsWith('/build/') ? await caches.match(url) : undefined;
    if (held) {
      await cache.put(url, held);
      return;
    }
    const response = await fetch(url, { cache: 'reload', credentials: 'same-origin' });
    if (response.ok) {
      await cache.put(url, response);
    }
  } catch (error) {
    console.warn('[app-sw] precache failed for', url, error);
  }
};

const precacheShellAssets = async (cache) => {
  const page = await cache.match(OFFLINE_URL);
  if (!page) {
    return;
  }
  const html = await page.text();
  const urls = [...html.matchAll(/(?:src|href)="([^"]+)"/g)]
    .map((match) => match[1].replace(/&amp;/g, '&'))
    .filter((url) => {
      try {
        const parsed = new URL(url, self.location.origin);
        return parsed.origin === self.location.origin && /\.(js|css|woff2?|png|svg|ico|webmanifest)(\?|$)/.test(parsed.pathname + parsed.search);
      } catch (error) {
        return false;
      }
    });
  await Promise.all([...new Set(urls)].map((url) => precache(cache, url)));
};

self.addEventListener('install', (event) => {
  self.skipWaiting();
  event.waitUntil(
    caches.open(STATIC_CACHE)
      .then((cache) => Promise.all(PRECACHE.map((url) => precache(cache, url))).then(() => precacheShellAssets(cache)))
  );
});

self.addEventListener('activate', (event) => {
  event.waitUntil(
    caches.keys()
      .then((names) => Promise.all(
        names.filter((name) => name.startsWith('app-static-') && name !== STATIC_CACHE).map((name) => caches.delete(name))
      ))
      .then(() => self.clients.claim())
  );
});

const cacheFirst = async (request) => {
  const cached = await caches.match(request);
  if (cached) {
    return cached;
  }
  const response = await fetch(request);
  if (response.ok) {
    const cache = await caches.open(STATIC_CACHE);
    await cache.put(request, response.clone());
  }
  return response;
};

const staleWhileRevalidate = async (event) => {
  const cache = await caches.open(RUNTIME_CACHE);
  const cached = (await caches.match(event.request, { ignoreVary: true }));
  const fresh = fetch(event.request).then(async (response) => {
    if (response.ok && (response.type === 'basic' || response.type === 'default')) {
      await cache.put(event.request, response.clone());
    }
    return response;
  });
  if (!cached) {
    return fresh;
  }
  event.waitUntil(fresh.catch(() => undefined));
  return cached;
};

const fetchQris = async (url) => {
  const sameOrigin = new URL(url, self.location.origin).origin === self.location.origin;
  if (sameOrigin) {
    return fetch(url, { cache: 'reload', credentials: 'same-origin' });
  }
  try {
    return await fetch(url, { cache: 'reload', mode: 'cors', credentials: 'omit' });
  } catch (error) {
    return fetch(url, { cache: 'reload', mode: 'no-cors', credentials: 'omit' });
  }
};

const keepQris = async (urls, refresh) => {
  const cache = await caches.open(QRIS_CACHE);
  const wanted = new Set(urls.map((url) => new URL(url, self.location.origin).href));
  const keys = await cache.keys();
  await Promise.all(keys.filter((request) => !wanted.has(request.url)).map((request) => cache.delete(request)));
  await Promise.all([...wanted].map(async (url) => {
    if (!refresh && await cache.match(url)) {
      return;
    }
    try {
      const response = await fetchQris(url);
      if (response.ok || response.type === 'opaque') {
        await cache.put(url, response);
      }
    } catch (error) {
      return;
    }
  }));
};

const qrisImage = async (request, otherwise) => {
  const cache = await caches.open(QRIS_CACHE);
  const held = await cache.match(request.url, { ignoreVary: true });
  if (!held) {
    return otherwise();
  }
  try {
    return await fetch(request);
  } catch (error) {
    return held;
  }
};

const isSuccessPage = (url) => url.pathname.startsWith(SUCCESS_PREFIX);

const isCashierPage = (url) => PAGE_URLS.includes(url.pathname) || isSuccessPage(url);

const pageKey = (url) => (isSuccessPage(url) ? keyOf(SUCCESS_SHELL) : keyOf(url.href));

const warmPages = async () => {
  const pages = await caches.open(PAGES_CACHE);
  const marker = await pages.match(WARM_KEY);
  const paths = [...PAGE_URLS, SUCCESS_SHELL];
  const missing = await Promise.all(paths.map(async (path) => !(await pages.match(pageKey(new URL(path, self.location.origin))))));
  if (marker && (await marker.text()) === BUILD_ID && !missing.includes(true)) {
    return;
  }
  await pages.put(WARM_KEY, new Response(BUILD_ID));
  await Promise.all([...PAGE_URLS, SUCCESS_SHELL].map(async (path) => {
    try {
      const response = await fetch(path, { credentials: 'same-origin', headers: { Accept: 'text/html' } });
      if (response.ok && !response.redirected && isHtml(response)) {
        await pages.put(pageKey(new URL(path, self.location.origin)), response);
      }
    } catch (error) {
      return;
    }
  }));
};

const networkFirstPage = async (request) => {
  const url = new URL(request.url);
  const key = pageKey(url);

  try {
    const response = await fetch(request);
    if (isCashierPage(url) && response.ok && !response.redirected && isHtml(response)) {
      const pages = await caches.open(PAGES_CACHE);
      await pages.put(key, response.clone());
    }
    return response;
  } catch (error) {
    const pages = await caches.open(PAGES_CACHE);
    return (await asRequested(await pages.match(key, { ignoreVary: true })))
      || (url.pathname.startsWith(POS_URL) ? await pages.match(keyOf(POS_URL), { ignoreVary: true }) : undefined)
      || (await caches.match(OFFLINE_URL, { ignoreVary: true }))
      || Response.error();
  }
};

self.addEventListener('fetch', (event) => {
  const { request } = event;
  const url = new URL(request.url);

  if (url.origin !== self.location.origin) {
    if (request.method === 'GET' && request.destination === 'image') {
      event.respondWith(qrisImage(request, () => fetch(request)));
    }
    return;
  }

  if (request.method === 'POST' && url.pathname === LOGOUT_URL) {
    event.waitUntil(caches.delete(PAGES_CACHE));
    return;
  }

  if (request.method !== 'GET' || NEVER_CACHE.includes(url.pathname)) {
    return;
  }

  if (url.pathname.startsWith('/build/')) {
    event.respondWith(cacheFirst(request));
  } else if (request.mode === 'navigate' || request.headers.has('X-Livewire-Navigate')) {
    if (url.pathname.startsWith(SCOPE) || url.pathname === SCOPE.replace(/\/$/, '')) {
      event.respondWith(networkFirstPage(request));
    }
  } else if (request.destination === 'image') {
    event.respondWith(qrisImage(request, () => staleWhileRevalidate(event)));
  } else if (STATIC_DESTINATIONS.includes(request.destination)) {
    event.respondWith(staleWhileRevalidate(event));
  }
});

self.addEventListener('message', (event) => {
  const data = event.data || {};

  if (data.type === 'scope' && data.scope) {
    event.waitUntil((async () => {
      const pages = await caches.open(PAGES_CACHE);
      const stored = await pages.match(SCOPE_KEY);
      if (!stored || (await stored.text()) !== data.scope) {
        await caches.delete(PAGES_CACHE);
        const fresh = await caches.open(PAGES_CACHE);
        await fresh.put(SCOPE_KEY, new Response(data.scope));
      }
      await warmPages();
    })());
  }

  if (data.type === 'warm' && Array.isArray(data.urls)) {
    event.waitUntil(caches.open(RUNTIME_CACHE).then((cache) => Promise.all(
      data.urls
        .filter((url) => new URL(url, self.location.origin).origin === self.location.origin)
        .map(async (url) => {
          if (await caches.match(url)) {
            return;
          }
          try {
            const response = await fetch(url, { credentials: 'same-origin' });
            if (response.ok) {
              await cache.put(url, response);
            }
          } catch (error) {
            return;
          }
        })
    )));
  }

  if (data.type === 'qris' && Array.isArray(data.urls)) {
    event.waitUntil(keepQris(data.urls.filter((url) => typeof url === 'string' && url !== ''), !!data.refresh));
  }
});

const idb = (request) => new Promise((resolve, reject) => {
  request.onsuccess = () => resolve(request.result);
  request.onerror = () => reject(request.error);
});

const openDb = (name) => new Promise((resolve, reject) => {
  const request = indexedDB.open(name);
  request.onsuccess = () => resolve(request.result);
  request.onerror = () => reject(request.error);
  request.onupgradeneeded = () => {
    request.transaction.abort();
    reject(new Error('no database'));
  };
});

const replayOutbox = async () => {
  const metaDb = await openDb(META_DB);
  const current = await idb(metaDb.transaction('meta', 'readonly').objectStore('meta').get('current'));
  metaDb.close();
  if (!current || !current.dbName) {
    return;
  }

  const db = await openDb(current.dbName);
  const store = (mode) => db.transaction('outbox', mode).objectStore('outbox');
  const rows = (await idb(store('readonly').getAll()))
    .filter((row) => row.status === 'pending' || row.status === 'held')
    .sort((a, b) => String(a.created_at).localeCompare(String(b.created_at)));

  try {
    for (const row of rows) {
      row.status = 'syncing';
      row.attempts = (row.attempts || 0) + 1;
      row.last_attempt_at = new Date().toISOString();
      await idb(store('readwrite').put(row));

      let response;
      try {
        const url = row.kind === 'cash' ? (current.cashUrl || CASH_URL) : (current.syncUrl || SYNC_URL);
        response = await fetch(url, {
          method: 'POST',
          credentials: 'same-origin',
          headers: {
            'Content-Type': 'application/json',
            Accept: 'application/json',
            'X-Requested-With': 'XMLHttpRequest',
            'X-CSRF-TOKEN': current.csrf || '',
          },
          body: JSON.stringify(row.payload),
        });
      } catch (error) {
        row.status = 'pending';
        await idb(store('readwrite').put(row));
        throw error;
      }

      const body = await response.json().catch(() => null);
      if (response.status === 200 || response.status === 201) {
        row.status = 'synced';
        row.synced_at = new Date().toISOString();
        row.result = body;
      } else if (response.status === 409 || response.status === 422) {
        row.status = response.status === 409 ? 'held' : 'rejected';
        row.result = body;
      } else {
        row.status = 'pending';
        await idb(store('readwrite').put(row));
        return;
      }
      await idb(store('readwrite').put(row));
    }
  } finally {
    db.close();
  }
};

self.addEventListener('sync', (event) => {
  if (event.tag !== SYNC_TAG) {
    return;
  }

  event.waitUntil((async () => {
    const windows = await self.clients.matchAll({ type: 'window' });
    if (windows.length > 0) {
      windows.forEach((client) => client.postMessage({ type: 'sync' }));
      return;
    }
    await replayOutbox();
  })());
});
