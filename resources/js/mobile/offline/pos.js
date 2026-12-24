import { quickAmounts, unitOf } from './calc.js'
import { printSale } from './receipt.js'

/**
 * Alpine.data('appOfflinePos', (screen) => …): the offline till drawn over a POS screen
 * while $store.appOffline.active (or over /app/offline). Views: catalog, cart, pay, done,
 * outbox. All data comes from the store (IndexedDB); nothing here talks to Livewire.
 */
const SHOWN = 60

export const offlinePos = (screen = 'catalog') => ({
  view: screen === 'cart' || screen === 'payment' ? (screen === 'payment' ? 'pay' : 'cart') : 'catalog',
  outboxOpen: false,
  search: '',
  category: '',
  detail: null,
  memberSearch: '',
  memberOpen: false,
  methodId: null,
  received: '',
  error: null,
  sending: false,
  done: null,

  get s () {
    return this.$store.appOffline
  },

  init () {
    if (window.location.hash === '#offline-outbox') this.outboxOpen = true
    this.$watch('$store.appOffline.active', (active) => {
      if (active) this.view = screen === 'payment' ? 'pay' : (screen === 'cart' ? 'cart' : 'catalog')
    })
  },

  get visible () {
    return this.s.active || this.outboxOpen
  },

  t (key, replace) {
    return this.s.t(key, replace)
  },

  money (value) {
    return window.appMoney ? window.appMoney(value) : String(value)
  },

  qty (value) {
    const n = Number(value) || 0
    return Number.isInteger(n) ? String(n) : String(Number(n.toFixed(2)))
  },

  get matches () {
    const query = this.search.trim().toLowerCase()
    const category = this.category === '' ? null : Number(this.category)

    return this.s.products.filter((p) => {
      if (category !== null && Number(p.category_id) !== category) return false
      if (query === '') return true
      return String(p.name).toLowerCase().includes(query) ||
        String(p.sku || '').toLowerCase().includes(query) ||
        (p.barcodes || []).some((code) => String(code).toLowerCase().includes(query))
    })
  },

  get shown () {
    return this.matches.slice(0, SHOWN)
  },

  inCart (productId) {
    return this.s.cart.lines.filter((l) => l.product_id === Number(productId)).reduce((sum, l) => sum + l.qty, 0)
  },

  sellable (product) {
    return !product.tracks_stock || this.s.available(product.id) - this.s.baseQty(product.id) >= 1
  },

  stockLabel (product) {
    return this.qty(Math.max(0, this.s.available(product.id)))
  },

  async quickAdd (product) {
    await this.report(this.s.add(product.id, 1), this.t(':name added', { name: product.name }))
  },

  async submitSearch () {
    const product = this.s.findByCode(this.search)
    if (!product) return

    await this.quickAdd(product)
    this.search = ''
  },

  openDetail (product) {
    const line = this.s.cart.lines.find((l) => l.product_id === product.id && !l.price_unit_id)
    this.detail = { product, key: null, qty: 1, price_unit_id: '', note: line?.note || '', discount: '' }
  },

  openLine (line) {
    const product = this.s.product(line.product_id)
    if (!product) return
    this.detail = { product, key: line.key, qty: line.qty, price_unit_id: line.price_unit_id || '', note: line.note || '', discount: line.discount_price || '' }
  },

  detailPrice () {
    if (!this.detail) return 0
    const unit = unitOf(this.detail.product, this.detail.price_unit_id)
    return unit ? unit.selling_price : this.detail.product.selling_price
  },

  async saveDetail () {
    const d = this.detail
    if (!d) return

    let error
    if (d.key) {
      const line = this.s.cart.lines.find((l) => l.key === d.key)
      const unitChanged = String(line?.price_unit_id || '') !== String(d.price_unit_id || '')
      if (unitChanged) {
        await this.s.removeLine(d.key)
        error = await this.s.add(d.product.id, d.qty, d.price_unit_id || null, d.note, d.discount)
      } else {
        error = await this.s.updateLine(d.key, { qty: d.qty, note: d.note, discount_price: d.discount })
      }
    } else {
      error = await this.s.add(d.product.id, d.qty, d.price_unit_id || null, d.note, d.discount)
    }

    if (!error) this.detail = null
    await this.report(error, d.key ? null : this.t(':name added', { name: d.product.name }))
  },

  async report (pending, success = null) {
    const error = await pending
    if (error) this.s.toast(error, 'danger')
    else if (success) this.s.toast(success, 'success')
    return !error
  },

  lineTotal (line, i) {
    return this.s.totals.products[this.s.cart.lines.length - 1 - i]?.price ?? 0
  },

  lineIssue (i) {
    return !!this.s.issues['lines.' + (this.s.cart.lines.length - 1 - i)]
  },

  lineName (line) {
    const product = this.s.product(line.product_id)
    const unit = unitOf(product, line.price_unit_id)
    return (product?.name || '#' + line.product_id) + (unit ? ' · ' + unit.unit : '')
  },

  get filteredMembers () {
    const query = this.memberSearch.trim().toLowerCase()
    return this.s.members
      .filter((m) => query === '' || String(m.name).toLowerCase().includes(query) || String(m.code || '').toLowerCase().includes(query))
      .slice(0, 30)
  },

  memberName (id) {
    return this.s.members.find((m) => Number(m.id) === Number(id))?.name || null
  },

  get offlineMethods () {
    return this.s.paymentMethods
  },

  get method () {
    return this.s.paymentMethods.find((m) => Number(m.id) === Number(this.methodId)) || null
  },

  get due () {
    return this.s.totals.amount_due
  },

  get quick () {
    return this.s.settings.features?.quick_amounts ? quickAmounts(this.due, this.s.settings.currency) : []
  },

  get change () {
    return (Number(this.received) || 0) - this.due
  },

  get canPay () {
    if (this.sending || !this.method || !this.method.offline || this.s.cart.lines.length === 0) return false
    if (Object.keys(this.s.issues).length > 0) return false
    if (this.method.type === 'cash') return (Number(this.received) || 0) + 0.0001 >= this.due
    return true
  },

  goPay () {
    if (Object.keys(this.s.issues).length > 0) {
      this.s.toast(this.t('Fix the cart first.'), 'danger')
      return
    }
    const methods = this.s.paymentMethods.filter((m) => m.offline)
    const preferred = methods.find((m) => Number(m.id) === Number(this.methodId)) || methods.find((m) => m.type === 'cash') || methods[0]
    this.methodId = preferred ? preferred.id : null
    this.received = ''
    this.view = 'pay'
  },

  async pay () {
    if (!this.canPay) return
    this.sending = true
    this.error = null
    try {
      this.done = await this.s.checkout(this.methodId, this.received)
      this.view = 'done'
    } catch (error) {
      this.error = error.message
      this.s.toast(error.message, 'danger')
    } finally {
      this.sending = false
    }
  },

  doneSale () {
    if (!this.done) return null
    return this.s.outbox.find((sale) => sale.client_reference === this.done.client_reference) || this.done
  },

  newSale () {
    this.done = null
    this.received = ''
    this.view = 'catalog'
  },

  async print (sale) {
    const how = await printSale(sale, { t: (key) => this.t(key), printerSrc: this.s.config.urls.printer })
    if (how === 'printer') this.s.toast(this.t('Sent to the printer'), 'success')
  },

  statusColor (status) {
    return { synced: 'success', pending: 'warning', syncing: 'warning', held: 'warning', rejected: 'danger' }[status] || 'gray'
  },

  statusLabel (status) {
    return this.t('status.' + status)
  },

  differenceText (difference) {
    switch (difference.type) {
      case 'total_changed': return this.t('Total changed from :offline to :server', { offline: this.money(difference.offline), server: this.money(difference.server) })
      case 'cash_short': return this.t('Cash received :received is :short short of the new total', { received: this.money(difference.received), short: this.money(difference.short) })
      case 'shift_changed': return this.t('Recorded in the current shift')
      default: return difference.type
    }
  },

  errorList (sale) {
    const errors = sale.result?.errors || {}
    return Object.values(errors).flat()
  },

  async backOnline () {
    if (this.s.cart.lines.length > 0) {
      this.s.toast(this.t('Finish or clear the offline cart first.'), 'danger')
      return
    }
    await this.s.sync()
    this.s.leaveOfflineMode()
    if (this.s.config.standalone || !this.s.config.authenticated) {
      window.location.href = this.s.config.urls.pos
    } else {
      window.location.reload()
    }
  },

  closeOutbox () {
    this.outboxOpen = false
    if (window.location.hash === '#offline-outbox') history.replaceState(null, '', window.location.pathname + window.location.search)
  },
})
