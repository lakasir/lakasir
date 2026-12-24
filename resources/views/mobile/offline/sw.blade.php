const BUILD_ID = '{{ $buildId }}';
const STATIC_CACHE = 'app-static-' + BUILD_ID;
const RUNTIME_CACHE = 'app-runtime';
const PAGES_CACHE = 'app-pages';
const PRECACHE = @json($precache);
const OFFLINE_URL = @json($offlineUrl);
const POS_URL = @json($posUrl);
const PAGE_URLS = @json($pageUrls);
const SYNC_URL = @json($syncUrl);
const LOGOUT_URL = @json($logoutUrl);
const SCOPE = @json($scope);
const SCOPE_KEY = '/__app-offline-scope';
const SYNC_TAG = 'app-offline-outbox';
const META_DB = 'lakasir-app-offline-meta';
const STATIC_DESTINATIONS = ['image', 'font', 'style', 'script', 'manifest'];
const NEVER_CACHE = ['/app/offline/ping', '/app/offline/snapshot', '/app/offline/sales', '/app/sw.js'];

/*
 * Service worker of the mobile app, scoped to /app/ (the /member worker at
 * /serviceworker.js keeps scope / and its own behaviour).
 *
 * - Build assets: cache first (hashed names). Scripts, styles, fonts, images: stale
 *   while revalidate. Livewire updates, POSTs and the offline JSON endpoints: network only.
 * - Pages: network first. The cashier screens (PAGE_URLS) are kept for one session
 *   scope at a time, so an offline reload still opens the cashier; any other /app page
 *   offline falls back to the cached cashier, then to OFFLINE_URL.
 * - Background Sync (SYNC_TAG): an open tab sends the queue itself; with no tab open the
 *   worker replays the outbox from IndexedDB with the same request the page makes.
 */

const keyOf = (url) => {
  const parsed = new URL(url, self.location.origin);
  return parsed.origin + parsed.pathname;
};

const isHtml = (response) => (response.headers.get('Content-Type') || '').includes('text/html');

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

const isCashierPage = (url) => PAGE_URLS.includes(url.pathname);

const networkFirstPage = async (request) => {
  const url = new URL(request.url);
  const key = keyOf(request.url);

  try {
    const response = await fetch(request);
    if (isCashierPage(url) && response.ok && !response.redirected && isHtml(response)) {
      const pages = await caches.open(PAGES_CACHE);
      await pages.put(key, response.clone());
    }
    return response;
  } catch (error) {
    const pages = await caches.open(PAGES_CACHE);
    return (await pages.match(key, { ignoreVary: true }))
      || (url.pathname.startsWith(POS_URL) ? await pages.match(keyOf(POS_URL), { ignoreVary: true }) : undefined)
      || (await caches.match(OFFLINE_URL, { ignoreVary: true }))
      || Response.error();
  }
};

self.addEventListener('fetch', (event) => {
  const { request } = event;
  const url = new URL(request.url);

  if (url.origin !== self.location.origin) {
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

  if (data.type === 'clear-pages') {
    event.waitUntil(caches.delete(PAGES_CACHE));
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
        response = await fetch(current.syncUrl || SYNC_URL, {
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
