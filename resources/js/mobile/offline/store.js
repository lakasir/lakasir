import { OfflineDb, meta } from './db.js'
import { calculate, issues, unitOf, uuid } from './calc.js'

/**
 * The offline till state, registered as Alpine.store('appOffline').
 *
 * - Snapshot: GET config.urls.snapshot?version=… on start, on 'online', every 5 minutes
 *   and after a sync; kept in IndexedDB (kv + products).
 * - Offline mode (active): set when the network goes away or a Livewire request fails;
 *   the POS screens then show the Alpine till (resources/views/mobile/offline/pos.blade.php).
 * - Cart: the offline cart, seeded from the server cart when offline mode starts.
 * - Outbox: queued sales with a client reference, replayed one by one to
 *   config.urls.sync (OfflineSync on the server). Statuses: pending, syncing, synced,
 *   held (shift closed, retried on every sync), rejected (waits for the cashier).
 */
export const CONFIG_KEY = 'lakasir.app.offline'
export const SYNC_TAG = 'app-offline-outbox'
const REFRESH_EVERY = 5 * 60 * 1000
const KEEP_SYNCED = 3 * 24 * 60 * 60 * 1000
const OPEN_STATUSES = ['pending', 'syncing', 'held', 'rejected']

export const readConfig = () => {
  const live = window.lakasirOffline || null

  if (live) {
    try {
      const { csrf, ...stored } = live
      localStorage.setItem(CONFIG_KEY, JSON.stringify(stored))
    } catch (e) {}
    return live
  }

  try {
    const stored = JSON.parse(localStorage.getItem(CONFIG_KEY) || 'null')
    return stored ? { ...stored, authenticated: false, standalone: true } : null
  } catch (e) {
    return null
  }
}

const index = { byId: new Map(), byCode: new Map(), pendingStock: new Map() }

const emptyCart = () => ({
  lines: [],
  order: { member_id: null, table_id: null, discount_price: 0, note: '' },
  server_cart_ids: [],
  dropped: [],
})

const isNetworkError = (error) => error instanceof TypeError || error?.name === 'AbortError'

const timeout = (ms) => {
  const controller = new AbortController()
  setTimeout(() => controller.abort(), ms)
  return controller.signal
}

export const createStore = (config) => ({
  config,
  ready: false,
  online: navigator.onLine,
  active: false,
  reason: null,
  hasData: false,
  version: null,
  generatedAt: null,
  settings: { features: {} },
  shop: {},
  cashier: {},
  shift: { enabled: false, open: true, id: null },
  categories: [],
  products: [],
  paymentMethods: [],
  members: [],
  tables: [],
  vouchers: [],
  outbox: [],
  cart: emptyCart(),
  serverCart: null,
  syncing: false,
  refreshing: false,
  authNeeded: false,
  lastSyncAt: null,
  lastError: null,
  csrf: config.csrf || null,
  db: null,

  t (key, replace = {}) {
    let text = (this.config.t || {})[key] ?? key
    for (const [name, value] of Object.entries(replace)) text = text.replaceAll(':' + name, value)
    return text
  },

  get pending () {
    return this.outbox.filter((sale) => sale.status === 'pending' || sale.status === 'syncing').length
  },

  get attention () {
    return this.outbox.filter((sale) => sale.status === 'held' || sale.status === 'rejected').length
  },

  get unsent () {
    return this.outbox.filter((sale) => OPEN_STATUSES.includes(sale.status)).length
  },

  get canSell () {
    return this.hasData && this.shift.open !== false
  },

  product (id) {
    return index.byId.get(Number(id)) || null
  },

  findByCode (code) {
    const key = String(code || '').trim()
    return key === '' ? null : (index.byCode.get(key) || null)
  },

  async init () {
    if (this.ready || !this.config?.scope) return

    this.db = new OfflineDb(this.config.scope)
    await this.load()

    if (this.config.authenticated) {
      await meta.put({
        key: 'current',
        scope: this.config.scope,
        dbName: this.db.name,
        syncUrl: this.config.urls.sync,
        csrf: this.csrf,
        updatedAt: new Date().toISOString(),
      }).catch(() => {})
    } else {
      this.csrf = (await meta.get('current').catch(() => null))?.csrf || null
    }

    this.ready = true

    window.addEventListener('online', () => this.cameOnline())
    window.addEventListener('offline', () => this.goOffline('network'))

    if (!navigator.onLine) {
      this.goOffline('network')
    } else if (this.config.authenticated) {
      this.refresh().then(() => this.sync())
    } else {
      this.probe()
    }

    setInterval(() => {
      if (this.online && this.config.authenticated) this.refresh()
    }, REFRESH_EVERY)

    setInterval(() => {
      if (this.active || !this.online) this.probe().then((up) => up && this.sync())
    }, 20000)
  },

  async load () {
    const snapshot = await this.db.getValue('snapshot')
    const products = await this.db.all('products')
    this.applySnapshot(snapshot, products)
    this.cart = { ...emptyCart(), ...(await this.db.getValue('cart', emptyCart())) }
    await this.loadOutbox()
  },

  applySnapshot (snapshot, products) {
    if (!snapshot) return

    this.version = snapshot.version
    this.generatedAt = snapshot.generated_at
    this.settings = snapshot.settings || { features: {} }
    if (this.config.standalone && this.settings.currency) window.lakasirCurrency = this.settings.currency
    this.shop = snapshot.shop || {}
    this.cashier = snapshot.cashier || {}
    this.shift = snapshot.shift || this.shift
    this.categories = snapshot.categories || []
    this.paymentMethods = snapshot.payment_methods || []
    this.members = snapshot.members || []
    this.tables = snapshot.tables || []
    this.vouchers = snapshot.vouchers || []

    if (products) {
      index.byId = new Map(products.map((p) => [Number(p.id), p]))
      index.byCode = new Map()
      products.forEach((p) => {
        ;(p.barcodes || []).forEach((code) => index.byCode.set(String(code), p))
        if (p.sku) index.byCode.set(String(p.sku), p)
      })
      this.products = products.slice().sort((a, b) => String(a.name).localeCompare(String(b.name)) || a.id - b.id)
    }

    this.hasData = index.byId.size > 0 || !!snapshot.version
  },

  async loadOutbox () {
    const rows = await this.db.all('outbox')
    const now = Date.now()
    const stale = rows.filter((row) => row.status === 'synced' && now - Date.parse(row.synced_at || row.created_at) > KEEP_SYNCED)
    for (const row of stale) await this.db.delete('outbox', row.client_reference)

    const kept = rows.filter((row) => !stale.includes(row))
    for (const row of kept) {
      if (row.status === 'syncing' && now - Date.parse(row.last_attempt_at || row.created_at) > 60000) {
        row.status = 'pending'
        await this.db.put('outbox', row)
      }
    }

    this.outbox = kept.sort((a, b) => String(b.created_at).localeCompare(String(a.created_at)))
    index.pendingStock = new Map()
    this.outbox.filter((sale) => OPEN_STATUSES.includes(sale.status)).forEach((sale) => {
      ;(sale.local?.stock || []).forEach(([id, qty]) => index.pendingStock.set(id, (index.pendingStock.get(id) || 0) + qty))
    })
  },

  async refresh () {
    if (!this.config.authenticated || this.refreshing) return

    this.refreshing = true
    try {
      const url = this.config.urls.snapshot + (this.version ? '?version=' + encodeURIComponent(this.version) : '')
      const response = await fetch(url, { headers: { Accept: 'application/json' }, credentials: 'same-origin', cache: 'no-store', signal: timeout(30000) })

      if (response.status === 401 || response.status === 419) {
        this.authNeeded = true
        return
      }
      if (!response.ok) return

      const body = await response.json()
      this.online = true
      this.csrf = body.csrf_token || this.csrf
      await meta.put({ key: 'current', scope: this.config.scope, dbName: this.db.name, syncUrl: this.config.urls.sync, csrf: this.csrf, updatedAt: new Date().toISOString() }).catch(() => {})

      if (body.unchanged) {
        const snapshot = await this.db.getValue('snapshot')
        if (snapshot) {
          snapshot.shift = body.shift
          await this.db.setValue('snapshot', snapshot)
          this.shift = body.shift
        }
      } else {
        const { products, cart, csrf_token: csrfToken, unchanged, ...snapshot } = body
        await this.db.replaceProducts(products || [])
        await this.db.setValue('snapshot', snapshot)
        this.applySnapshot(snapshot, products || [])
      }
      if (!this.active) this.rememberServerCart(body.cart)
    } catch (error) {
      if (isNetworkError(error)) this.online = false
    } finally {
      this.refreshing = false
    }
  },

  rememberServerCart (cart) {
    if (cart && Array.isArray(cart.lines)) this.serverCart = cart
  },

  async probe () {
    if (!navigator.onLine) {
      this.online = false
      return false
    }

    try {
      const response = await fetch(this.config.urls.ping + '?t=' + Date.now(), { cache: 'no-store', credentials: 'same-origin', signal: timeout(6000) })
      this.online = response.ok
    } catch (error) {
      this.online = false
    }

    return this.online
  },

  goOffline (reason) {
    this.online = false
    if (this.active) return

    this.reason = reason
    this.active = true
    document.documentElement.classList.add('app-offline-mode')
    this.seedFromServerCart()
    window.dispatchEvent(new CustomEvent('app-offline-mode', { detail: { active: true, reason } }))
  },

  async cameOnline () {
    if (await this.probe()) {
      await this.refresh()
      await this.sync()
    }
  },

  leaveOfflineMode () {
    this.active = false
    document.documentElement.classList.remove('app-offline-mode')
    window.dispatchEvent(new CustomEvent('app-offline-mode', { detail: { active: false } }))
  },

  serverCartFromPage () {
    const el = [...document.querySelectorAll('script[data-app-offline-cart]')].pop()
    if (!el) return this.serverCart || null

    try {
      return JSON.parse(el.textContent || 'null')
    } catch (e) {
      return this.serverCart || null
    }
  },

  async seedFromServerCart () {
    const server = this.serverCartFromPage()
    if (!server || !Array.isArray(server.lines) || server.lines.length === 0 || this.cart.lines.length > 0) return

    const known = new Set(this.outbox.flatMap((sale) => sale.payload?.server_cart_ids || []))
    const lines = server.lines.filter((line) => !known.has(line.id) && this.product(line.product_id))
    if (lines.length === 0) return

    const order = server.order || {}
    const dropped = []
    if (order.voucher) dropped.push('voucher')
    if (order.friend_price) dropped.push('friend_price')
    if (order.channel && order.channel !== 'direct') dropped.push('channel')

    this.cart = {
      lines: lines.map((line) => ({
        key: line.product_id + ':' + (line.price_unit_id || ''),
        product_id: Number(line.product_id),
        price_unit_id: line.price_unit_id ? Number(line.price_unit_id) : null,
        qty: Number(line.qty),
        discount_price: this.settings.features?.discount ? Number(line.discount_price || 0) : 0,
        note: line.note || '',
      })).reverse(),
      order: {
        member_id: this.settings.features?.members ? (order.member_id || null) : null,
        table_id: order.table_id || null,
        discount_price: this.settings.features?.discount && !order.voucher ? Number(order.discount_price || 0) : 0,
        note: order.note || '',
      },
      server_cart_ids: lines.map((line) => line.id),
      dropped,
    }
    await this.saveCart()
  },

  async saveCart () {
    await this.db.setValue('cart', JSON.parse(JSON.stringify(this.cart)))
  },

  baseQty (productId, exceptKey = null) {
    return this.cart.lines
      .filter((line) => line.product_id === Number(productId) && line.key !== exceptKey)
      .reduce((sum, line) => sum + line.qty * Number(unitOf(this.product(productId), line.price_unit_id)?.stock ?? 1), 0)
  },

  available (productId) {
    const product = this.product(productId)
    if (!product || !product.tracks_stock) return Infinity
    return Number(product.available_stock || 0) - (index.pendingStock.get(Number(productId)) || 0)
  },

  room (productId, priceUnitId = null, exceptKey = null) {
    const product = this.product(productId)
    if (!product || !product.tracks_stock) return Infinity
    const per = Number(unitOf(product, priceUnitId)?.stock ?? 1)
    return Math.floor((this.available(productId) - this.baseQty(productId, exceptKey)) / per)
  },

  async add (productId, qty = 1, priceUnitId = null, note = null, discount = null) {
    const product = this.product(productId)
    if (!product) return this.t('Product not found')

    qty = Number(qty)
    if (!(qty >= 1)) return this.t('Quantity must be at least 1')

    const unitId = priceUnitId ? Number(priceUnitId) : null
    if (unitId && !unitOf(product, unitId)) return this.t('Price unit not found')

    const key = product.id + ':' + (unitId || '')
    const line = this.cart.lines.find((l) => l.key === key)
    const next = (line?.qty || 0) + qty

    if (product.tracks_stock && this.room(product.id, unitId, key) < next) return this.t('Stock is out')

    if (line) {
      line.qty = next
      if (note && String(note).trim() !== '') line.note = String(note).trim().slice(0, 255)
      if (discount !== null && discount !== '' && this.settings.features?.discount) line.discount_price = Math.max(0, Number(discount) || 0)
    } else {
      this.cart.lines.unshift({
        key,
        product_id: product.id,
        price_unit_id: unitId,
        qty: next,
        discount_price: discount !== null && discount !== '' && this.settings.features?.discount ? Math.max(0, Number(discount) || 0) : 0,
        note: note ? String(note).trim().slice(0, 255) : '',
      })
    }

    await this.saveCart()
    return null
  },

  async setQty (key, qty) {
    const line = this.cart.lines.find((l) => l.key === key)
    if (!line) return null

    qty = Number(qty)
    if (!(qty > 0)) return this.removeLine(key)
    if (qty < 1) return this.t('Quantity must be at least 1')
    if (this.room(line.product_id, line.price_unit_id, key) < qty) return this.t('Stock is out')

    line.qty = qty
    await this.saveCart()
    return null
  },

  async updateLine (key, changes) {
    const line = this.cart.lines.find((l) => l.key === key)
    if (!line) return null

    if ('discount_price' in changes && this.settings.features?.discount) line.discount_price = Math.max(0, Number(changes.discount_price) || 0)
    if ('note' in changes) line.note = String(changes.note || '').trim().slice(0, 255)
    await this.saveCart()

    return 'qty' in changes ? this.setQty(key, changes.qty) : null
  },

  async removeLine (key) {
    this.cart.lines = this.cart.lines.filter((l) => l.key !== key)
    if (this.cart.lines.length === 0) {
      this.cart = { ...emptyCart(), server_cart_ids: this.cart.server_cart_ids }
    }
    await this.saveCart()
    return null
  },

  async clearCart () {
    this.cart = emptyCart()
    await this.saveCart()
  },

  async setOrder (changes) {
    this.cart.order = { ...this.cart.order, ...changes }
    if (!this.settings.features?.discount) this.cart.order.discount_price = 0
    await this.saveCart()
  },

  checkoutInput (payment = {}) {
    const note = String(this.cart.order.note || '').trim()

    return {
      products: this.cart.lines.slice().reverse().map((line) => {
        const row = { product_id: line.product_id, qty: line.qty, discount_price: Number(line.discount_price || 0) }
        if (line.price_unit_id) row.price_unit_id = line.price_unit_id
        if (line.note) row.note = line.note
        return row
      }),
      member_id: this.cart.order.member_id || null,
      table_id: this.cart.order.table_id || null,
      discount_price: Number(this.cart.order.discount_price || 0),
      voucher: null,
      note: note !== '' ? note.slice(0, 255) : null,
      friend_price: false,
      channel: 'direct',
      payment_method_id: null,
      ...payment,
    }
  },

  get totals () {
    if (this.cart.lines.length === 0) {
      return { products: [], subtotal: 0, total_discount_per_item: 0, discount_price: 0, tax: 0, tax_price: 0, total_price: 0, total_qty: 0, amount_due: 0, payed_money: 0, money_changes: 0 }
    }
    return calculate(this.checkoutInput(), index.byId, this.settings)
  },

  get issues () {
    return this.cart.lines.length === 0 ? {} : issues(this.totals)
  },

  get count () {
    return this.cart.lines.reduce((sum, line) => sum + Number(line.qty), 0)
  },

  /**
   * Queue the sale. Cash needs the received amount to cover the total; other offline
   * methods pay the total. Returns the outbox record.
   */
  async checkout (methodId, received) {
    const method = this.paymentMethods.find((m) => Number(m.id) === Number(methodId))
    if (!method || !method.offline) throw new Error(this.t('This payment method needs a connection.'))
    if (this.cart.lines.length === 0) throw new Error(this.t('The cart is empty'))
    if (Object.keys(this.issues).length > 0) throw new Error(this.t('Fix the cart first.'))

    const due = this.totals.amount_due
    const isCash = method.type === 'cash'
    const payed = isCash ? Number(received || 0) : due
    if (isCash && payed + 0.0001 < due) throw new Error(this.t('Not enough cash'))

    const reference = uuid()
    const input = this.checkoutInput({ payment_method_id: method.id, payed_money: payed, expected_total: due })
    const totals = calculate(input, index.byId, this.settings)
    const createdAt = new Date().toISOString()
    const member = this.members.find((m) => Number(m.id) === Number(input.member_id))
    const table = this.tables.find((m) => Number(m.id) === Number(input.table_id))

    const record = {
      client_reference: reference,
      created_at: createdAt,
      status: 'pending',
      attempts: 0,
      payload: {
        client_reference: reference,
        input,
        sold_at: createdAt,
        shift_id: this.shift.id || null,
        server_cart_ids: this.cart.server_cart_ids || [],
      },
      local: {
        number: 'OFF-' + reference.slice(0, 8).toUpperCase(),
        cashier: this.cashier.name || '',
        shop: this.shop,
        member: member?.name || null,
        table: table?.number || null,
        method: { id: method.id, name: method.name, type: method.type },
        is_cash: isCash,
        lines: input.products.map((row, i) => {
          const product = this.product(row.product_id)
          const unit = unitOf(product, row.price_unit_id)
          return {
            name: product?.name || '#' + row.product_id,
            unit: unit ? unit.unit : (product?.unit || ''),
            qty: row.qty,
            price: totals.products[i].price,
            discount: row.discount_price || 0,
            note: row.note || null,
          }
        }),
        stock: input.products
          .filter((row) => this.product(row.product_id)?.tracks_stock)
          .map((row) => [row.product_id, row.qty * Number(unitOf(this.product(row.product_id), row.price_unit_id)?.stock ?? 1)]),
        totals,
        note: input.note,
      },
      result: null,
    }

    await this.db.put('outbox', JSON.parse(JSON.stringify(record)))
    await this.clearCart()
    await this.loadOutbox()
    this.requestBackgroundSync()
    if (navigator.onLine) this.sync()

    return record
  },

  requestBackgroundSync () {
    navigator.serviceWorker?.ready
      .then((registration) => registration.sync?.register(SYNC_TAG))
      .catch(() => {})
  },

  async sync () {
    if (this.syncing || !this.db || !navigator.onLine) return

    const queue = this.outbox
      .filter((sale) => sale.status === 'pending' || sale.status === 'held')
      .sort((a, b) => String(a.created_at).localeCompare(String(b.created_at)))
    if (queue.length === 0) return

    this.syncing = true
    let stored = 0
    try {
      for (const sale of queue) {
        const outcome = await this.send(sale)
        if (outcome === 'stop') break
        if (outcome === 'synced') stored++
      }
    } finally {
      this.syncing = false
      await this.loadOutbox()
    }

    if (stored > 0) {
      this.lastSyncAt = new Date().toISOString()
      this.toast(this.t(':count offline sales sent', { count: stored }), 'success')
      this.refresh()
    }
  },

  async send (sale) {
    const record = JSON.parse(JSON.stringify(sale))
    record.status = 'syncing'
    record.attempts = (record.attempts || 0) + 1
    record.last_attempt_at = new Date().toISOString()
    await this.db.put('outbox', record)

    let response
    try {
      response = await fetch(this.config.urls.sync, {
        method: 'POST',
        credentials: 'same-origin',
        headers: {
          'Content-Type': 'application/json',
          Accept: 'application/json',
          'X-Requested-With': 'XMLHttpRequest',
          'X-CSRF-TOKEN': this.csrf || '',
        },
        body: JSON.stringify(record.payload),
        signal: timeout(30000),
      })
    } catch (error) {
      record.status = 'pending'
      await this.db.put('outbox', record)
      this.online = false
      return 'stop'
    }

    if (response.status === 401 || response.status === 419) {
      record.status = 'pending'
      await this.db.put('outbox', record)
      this.authNeeded = true
      return 'stop'
    }

    const body = await response.json().catch(() => null)

    if (response.status === 200 || response.status === 201) {
      record.status = 'synced'
      record.synced_at = new Date().toISOString()
      record.result = body
      await this.db.put('outbox', record)
      if ((body?.differences || []).length > 0) this.toast(this.t('A sale was stored with a different total. Check the pending sales.'), 'danger')
      return 'synced'
    }

    if (response.status === 409 || response.status === 422 || response.status === 403) {
      const wasHeld = sale.status === 'held'
      record.status = response.status === 409 ? 'held' : 'rejected'
      record.result = body || { message: this.t('The sale was not accepted') }
      await this.db.put('outbox', record)
      if (!wasHeld) this.toast(record.result.message || this.t('The sale was not accepted'), 'danger')
      return response.status === 403 ? 'stop' : record.status
    }

    record.status = 'pending'
    record.result = { message: 'HTTP ' + response.status }
    await this.db.put('outbox', record)
    this.lastError = 'HTTP ' + response.status
    return 'stop'
  },

  async retry (reference) {
    const sale = this.outbox.find((s) => s.client_reference === reference)
    if (!sale || sale.status === 'synced') return

    sale.status = 'pending'
    await this.db.put('outbox', JSON.parse(JSON.stringify(sale)))
    await this.loadOutbox()
    await this.sync()
  },

  async discard (reference) {
    const sale = this.outbox.find((s) => s.client_reference === reference)
    if (!sale || sale.status === 'synced' || sale.status === 'syncing') return

    await this.db.delete('outbox', reference)
    await this.loadOutbox()
  },

  toast (message, type = 'success') {
    window.dispatchEvent(new CustomEvent('app-toast', { detail: { message, type } }))
  },
})
