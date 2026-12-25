import { readFileSync } from 'node:fs'
import { successReference } from '../../../../resources/js/mobile/offline/pos.js'

const { script, origin, shell, template, pages } = JSON.parse(readFileSync(0, 'utf8'))

const held = new Map(Object.entries(pages))
const cached = (key) => {
  const page = held.get(key)
  if (!page) return undefined
  const response = new Response(page.body, { status: 200, statusText: 'OK', headers: { 'Content-Type': 'text/html; charset=utf-8' } })
  Object.defineProperty(response, 'url', { value: page.url })
  return response
}
const cache = { match: async (key) => cached(typeof key === 'string' ? key : key.url), put: async () => {}, keys: async () => [], delete: async () => true }
const caches = { open: async () => cache, match: async (key) => cached(typeof key === 'string' ? key : key.url), delete: async () => true, keys: async () => [] }
const handlers = {}
const self = { location: { origin }, addEventListener: (type, handler) => { handlers[type] = handler }, skipWaiting: () => {}, clients: { claim: async () => {}, matchAll: async () => [] } }
const offline = async () => { throw new TypeError('Failed to fetch') }

new Function('self', 'caches', 'fetch', 'indexedDB', script)(self, caches, offline, {})

const serve = async (path, livewire) => {
  let answer
  handlers.fetch({
    request: { url: origin + path, method: 'GET', mode: livewire ? 'cors' : 'navigate', destination: livewire ? '' : 'document', headers: new Headers(livewire ? { 'X-Livewire-Navigate': '1' } : {}) },
    respondWith: (promise) => { answer = promise },
    waitUntil: () => {},
  })
  const response = await answer
  return { url: response.url, redirected: response.redirected, status: response.status, body: await response.text() }
}

process.stdout.write(JSON.stringify({
  livewire: await serve('/app/pos/success/abc-123', true),
  reload: await serve('/app/pos/success/abc-123', false),
  references: {
    fromUrl: successReference('/app/pos/success/abc-123', template, shell, 'last-1'),
    shell: successReference('/app/pos/success/' + shell, template, shell, 'last-1'),
    empty: successReference('/app/pos/success/', template, shell, 'last-1'),
    other: successReference('/app/pos/cart', template, shell, 'last-1'),
    nothing: successReference('/app/pos/success/' + shell, template, shell, null),
  },
}))
