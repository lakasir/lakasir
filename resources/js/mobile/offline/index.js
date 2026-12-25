import { createStore, readConfig } from './store.js'
import { appPos } from './pos.js'
import { appCash } from './cash.js'

/**
 * Offline support of the mobile app (/app), imported by resources/js/mobile.js.
 *
 * - Registers the /app/sw.js service worker (scope /app/) and tells it the session scope.
 * - Alpine.store('appOffline') (store.js, the local cart and outbox), Alpine.data('appPos')
 *   (pos.js, the cashier screens) and Alpine.data('appCash') (cash.js, cash in / out), the same in both modes.
 * - A Livewire request that fails on the network switches the cashier to offline mode.
 * - The offline badge in the top bar (layout) reads Alpine.store('appOffline').
 *
 * Config: window.lakasirOffline, rendered by resources/views/mobile/offline/head.blade.php
 * on signed-in pages, remembered in localStorage for the standalone offline page.
 */
const config = readConfig()

const registerServiceWorker = () => {
  if (!('serviceWorker' in navigator) || !config?.urls?.sw) return

  navigator.serviceWorker.register(config.urls.sw, { scope: config.swScope || '/app/' }).then(async () => {
    const registration = await navigator.serviceWorker.ready
    const worker = registration.active
    if (!worker) return

    if (config.authenticated && config.scope) worker.postMessage({ type: 'scope', scope: config.scope })

    const urls = [
      ...[...document.scripts].map((s) => s.src),
      ...[...document.querySelectorAll('link[rel="stylesheet"], link[rel="modulepreload"]')].map((l) => l.href),
    ].filter((url) => url && new URL(url, location.href).origin === location.origin)
    worker.postMessage({ type: 'warm', urls })
  }).catch((error) => console.warn('[app-offline] service worker not registered', error))

  navigator.serviceWorker.addEventListener('message', (event) => {
    if (event.data?.type === 'sync') window.Alpine?.store('appOffline')?.sync()
    if (event.data?.type === 'synced') window.Alpine?.store('appOffline')?.loadOutbox()
  })
}

const watchLivewire = (store) => {
  window.Livewire?.hook('request', ({ fail }) => {
    fail(({ status, content, preventDefault }) => {
      if (status === 503 && content === null) {
        if (document.querySelector('[data-app-pos]')) preventDefault()
        store.goOffline('request')
      } else if ([502, 503, 504].includes(status) && document.querySelector('[data-app-pos]')) {
        preventDefault()
        store.goOffline('server')
      }
    })
  })
}

const boot = () => {
  const Alpine = window.Alpine
  if (!Alpine || !config?.scope || Alpine.store('appOffline')) return

  Alpine.store('appOffline', createStore(config))
  Alpine.data('appPos', appPos)
  Alpine.data('appCash', appCash)
}

if (config?.scope) {
  document.addEventListener('alpine:init', boot)
  if (window.Alpine) boot()

  document.addEventListener('livewire:init', () => {
    const store = window.Alpine.store('appOffline')
    if (store) watchLivewire(store)
  })

  const start = () => {
    const store = window.Alpine?.store('appOffline')
    if (!store) return
    store.init()
  }
  document.addEventListener('alpine:initialized', start)
}

if (config?.urls) registerServiceWorker()
