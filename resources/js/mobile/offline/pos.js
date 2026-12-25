import { quickAmounts, unitOf } from './calc.js'
import { printSale } from './receipt.js'

/**
 * Alpine.data('appPos', (screen, options) => …): the cashier, one implementation for online and
 * offline. Every cashier screen (resources/views/livewire/app/pos: catalog, cart, payment, success)
 * renders from Alpine.store('appOffline'): the local cart in IndexedDB, totals from calc.js.
 * Livewire ($wire) is used only for what needs the server: voucher check, friend price check and
 * printing a stored receipt. Sales channels, their methods and fees come from the snapshot. From 840px the catalog page
 * also holds the cart pane and the payment / success modal (step, ?pay=1&sale=REF).
 *
 * options: { urls: { pos, cart, payment, success (with __REF__), shift }, successShell (record of the
 * success page the service worker keeps offline), dueDate, sale (server summary of a stored sale for
 * the success page) }.
 */
const PAGE = 40
const LAST_SALE = 'app-pos-last-sale'

/**
 * The sale the success page shows: the record in its URL, else (no record, or the offline shell's
 * placeholder record) the last sale paid in this tab.
 */
export const successReference = (pathname, template, shell, remembered) => {
  const prefix = new URL(String(template || ''), 'http://localhost').pathname.split('__REF__')[0]
  const path = String(pathname || '')
  const fromUrl = path.startsWith(prefix) ? decodeURIComponent(path.slice(prefix.length).split('/')[0]) : ''
  return fromUrl && fromUrl !== shell ? fromUrl : (remembered || null)
}

const rememberSale = (reference) => {
  try {
    sessionStorage.setItem(LAST_SALE, reference)
  } catch (error) {}
}

const rememberedSale = () => {
  try {
    return sessionStorage.getItem(LAST_SALE)
  } catch (error) {
    return null
  }
}

export const appPos = (screen = 'catalog', options = {}) => ({
  screen,
  urls: options.urls || {},
  step: 'cart',
  saleRef: null,
  serverSale: options.sale || null,
  search: '',
  category: '',
  limit: PAGE,
  detail: null,
  editing: null,
  discountAmount: null,
  voucherCode: '',
  voucherError: null,
  busy: null,
  customTotal: null,
  friendReason: '',
  friendErrors: {},
  orderNote: '',
  memberSearch: '',
  methodId: null,
  paid: '',
  dueDate: options.dueDate || null,
  sending: false,
  payStep: 'choose',
  rejection: null,
  seen: null,
  img: 'loading',
  started: false,
  wedge: '',
  wedgeAt: 0,

  get s () {
    return this.$store.appOffline
  },

  get ready () {
    return !!this.s && this.s.ready
  },

  get online () {
    return !!this.s && this.s.serverReady
  },

  init () {
    if (this.screen === 'catalog') {
      const params = new URLSearchParams(window.location.search)
      if (params.get('sale')) {
        this.step = 'success'
        this.saleRef = params.get('sale')
      } else if (params.get('pay')) {
        this.step = 'payment'
      }
      if (window.location.hash === '#offline-outbox') this.openSheet('pos-outbox')
    }
    if (this.screen === 'success') {
      this.saleRef = successReference(window.location.pathname, this.urls.success, options.successShell || 'local', rememberedSale())
      const wanted = this.saleRef && this.urls.success ? new URL(this.urls.success.replace('__REF__', encodeURIComponent(this.saleRef)), window.location.origin) : null
      if (wanted && wanted.pathname !== window.location.pathname) history.replaceState(history.state, '', wanted.pathname + window.location.search + window.location.hash)
    }

    this.whenReady(() => {
      if (this.screen === 'payment') {
        if (!this.guardPayment()) return
        this.startPayment()
      }
      if (this.screen === 'catalog' && this.step === 'payment') {
        if (this.guardPayment(false)) this.startPayment()
        else this.closeModal()
      }
      if (this.screen === 'catalog' && this.step === 'success' && !this.sale) this.closeModal()
    })
  },

  whenReady (run) {
    if (this.ready) return run()
    const stop = this.$watch('$store.appOffline.ready', (ready) => {
      if (!ready) return
      run()
      if (typeof stop === 'function') stop()
    })
  },

  t (key, replace) {
    return this.s ? this.s.t(key, replace) : key
  },

  money (value) {
    return window.appMoney ? window.appMoney(value) : String(value)
  },

  qty (value) {
    const n = Number(value) || 0
    return Number.isInteger(n) ? String(n) : String(Number(n.toFixed(2)))
  },

  rate (value) {
    return String(Number((Number(value) || 0).toFixed(2)))
  },

  toast (message, type = 'success') {
    window.dispatchEvent(new CustomEvent('app-toast', { detail: { message, type } }))
  },

  openSheet (name) {
    window.dispatchEvent(new CustomEvent('app-open-sheet', { detail: { name } }))
  },

  closeSheet () {
    window.dispatchEvent(new CustomEvent('app-close-sheet'))
  },

  navigate (url) {
    if (window.Livewire?.navigate) window.Livewire.navigate(url)
    else window.location.href = url
  },

  needsServer () {
    if (this.online) return false
    this.toast(this.t('This needs a connection.'), 'danger')
    return true
  },

  get matches () {
    if (!this.s) return []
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
    return this.matches.slice(0, this.limit)
  },

  get hasMore () {
    return this.matches.length > this.limit
  },

  more () {
    if (this.hasMore) this.limit += PAGE
  },

  clearFilters () {
    this.search = ''
    this.category = ''
    this.limit = PAGE
  },

  setCategory (id) {
    this.category = id === '' ? '' : String(id)
    this.limit = PAGE
  },

  inCart (productId) {
    return this.s.cart.lines.filter((l) => l.product_id === Number(productId)).reduce((sum, l) => sum + Number(l.qty), 0)
  },

  sellable (product) {
    return !product.tracks_stock || this.s.available(product.id) - this.s.baseQty(product.id) >= 1
  },

  stockOf (product) {
    return Math.max(0, this.s.available(product.id))
  },

  async report (pending, success = null) {
    const error = await pending
    if (error) this.toast(error, 'danger')
    else if (success) this.toast(success, 'success')
    return !error
  },

  async add (product) {
    const added = await this.report(this.s.add(product.id, 1), this.t(':name added', { name: product.name }))
    if (added) this.cartChanged()
    return added
  },

  async scan (code) {
    const product = this.s.findByCode(code)
    if (!product) {
      this.toast(this.t('No product with code :code', { code: String(code).trim() }), 'danger')
      return false
    }
    return this.add(product)
  },

  async submitSearch () {
    if (!this.s.settings.features?.barcode) return
    const product = this.s.findByCode(this.search)
    if (!product) return
    if (await this.add(product)) this.search = ''
  },

  wedgeKey (event, sheet) {
    const el = event.target
    const typing = el && (el.isContentEditable || ['INPUT', 'TEXTAREA', 'SELECT'].includes(el.tagName))
    if (sheet !== null || this.step !== 'cart' || typing || event.ctrlKey || event.metaKey || event.altKey) {
      this.wedge = ''
      return
    }
    const now = performance.now()
    const fast = now - this.wedgeAt <= 60
    if (event.key === 'Enter') {
      const code = this.wedge.trim()
      this.wedge = ''
      if (fast && code.length >= 3) {
        event.preventDefault()
        this.scan(code)
      }
      return
    }
    if (event.key.length !== 1) return
    this.wedge = (fast ? this.wedge : '') + event.key
    this.wedgeAt = now
  },

  cartChanged () {
    if (this.screen === 'catalog' && this.step !== 'cart') this.closeModal()
  },

  openProduct (product) {
    const existing = this.s.cart.lines.find((l) => l.product_id === product.id)
    this.detail = { product, qty: 1, price_unit_id: '', note: existing?.note || '', discount: null }
    this.openSheet('product')
  },

  detailMax () {
    if (!this.detail || !this.detail.product.tracks_stock) return null
    const room = this.s.room(this.detail.product.id, this.detail.price_unit_id || null)
    return room >= 1 ? room : null
  },

  detailRoom () {
    if (!this.detail || !this.detail.product.tracks_stock) return null
    return this.s.room(this.detail.product.id, this.detail.price_unit_id || null)
  },

  async saveDetail () {
    const d = this.detail
    if (!d) return
    const error = await this.s.add(d.product.id, d.qty, d.price_unit_id || null, d.note, d.discount)
    if (error) {
      this.toast(error, 'danger')
      return
    }
    this.closeSheet()
    this.toast(this.t(':name added', { name: d.product.name }))
    this.cartChanged()
  },

  unitLabel (product, unit = null) {
    return unit
      ? unit.unit + ' · ' + this.money(unit.selling_price)
      : (product.unit || this.t('Base unit')) + ' · ' + this.money(product.selling_price)
  },

  lineProduct (line) {
    return this.s.product(line.product_id)
  },

  lineName (line) {
    return this.lineProduct(line)?.name || '#' + line.product_id
  },

  lineTotal (index) {
    return this.s.totals.products[this.s.cart.lines.length - 1 - index]?.price ?? 0
  },

  lineSubtitle (line, index) {
    const unit = unitOf(this.lineProduct(line), line.price_unit_id)
    return this.qty(line.qty) + ' × ' + (unit ? unit.unit + ' · ' : '') + this.money(this.lineTotal(index) / Math.max(Number(line.qty), 0.0001))
  },

  lineIssue (index) {
    return !!this.s.issues['lines.' + (this.s.cart.lines.length - 1 - index)]
  },

  openLine (line) {
    const product = this.lineProduct(line)
    if (!product) {
      this.toast(this.t('This item is no longer in the cart.'), 'danger')
      return
    }
    this.editing = {
      key: line.key,
      product,
      qty: Number(line.qty),
      price_unit_id: line.price_unit_id ? String(line.price_unit_id) : '',
      note: line.note || '',
      discount: Number(line.discount_price || 0) || null,
    }
    this.openSheet('line')
  },

  lineMax () {
    if (!this.editing || !this.editing.product.tracks_stock) return null
    const room = this.s.room(this.editing.product.id, this.editing.price_unit_id || null, this.editing.key)
    return room >= 0 ? room : 0
  },

  async saveLine () {
    const l = this.editing
    if (!l) return
    const current = this.s.cart.lines.find((x) => x.key === l.key)
    let error = null
    if (!(Number(l.qty) > 0)) {
      await this.s.removeLine(l.key)
    } else if (current && String(current.price_unit_id || '') !== String(l.price_unit_id || '')) {
      const room = this.s.room(l.product.id, l.price_unit_id || null, l.key)
      if (l.product.tracks_stock && room < Number(l.qty)) {
        error = this.t('Stock is out')
      } else {
        await this.s.removeLine(l.key)
        error = await this.s.add(l.product.id, l.qty, l.price_unit_id || null, l.note, l.discount ?? 0)
      }
    } else {
      error = await this.s.updateLine(l.key, { qty: l.qty, note: l.note, discount_price: l.discount ?? 0 })
    }
    if (error) {
      this.toast(error, 'danger')
      return
    }
    this.closeSheet()
    this.afterLinesChanged()
  },

  async removeLine (key) {
    await this.s.removeLine(key)
    this.closeSheet()
    this.afterLinesChanged()
  },

  async bump (line, delta) {
    await this.report(this.s.setQty(line.key, Number(line.qty) + delta))
    this.afterLinesChanged()
  },

  afterLinesChanged () {
    if (this.screen === 'cart' && this.s.cart.lines.length === 0) this.navigate(this.urls.pos)
  },

  async clear () {
    await this.s.clearCart()
    this.toast(this.t('The cart is empty'))
    if (this.screen === 'cart') this.navigate(this.urls.pos)
  },

  get count () {
    return this.s ? this.s.count : 0
  },

  get order () {
    return this.s.cart.order
  },

  get totals () {
    return this.s.totals
  },

  get issues () {
    return this.s.issues
  },

  get orderDiscount () {
    const t = this.totals
    return Number(t.discount_price) - (t.friend_price ? Number(t.normal_amount_due) - Number(t.amount_due) : 0)
  },

  memberName (id) {
    return this.s.members.find((m) => Number(m.id) === Number(id))?.name || null
  },

  tableName (id) {
    return this.s.tables.find((t) => Number(t.id) === Number(id))?.number || null
  },

  get filteredMembers () {
    const query = this.memberSearch.trim().toLowerCase()
    return this.s.members
      .filter((m) => query === '' || [m.name, m.email, m.code].some((v) => String(v || '').toLowerCase().includes(query)))
      .slice(0, 20)
  },

  memberSubtitle (member) {
    return [member.code, member.email].filter(Boolean).join(' · ')
  },

  async selectMember (id) {
    await this.s.setOrder({ member_id: id })
    this.closeSheet()
  },

  async selectTable (id) {
    await this.s.setOrder({ table_id: id })
    this.closeSheet()
  },

  openDiscount () {
    const order = this.order
    this.discountAmount = !order.voucher && Number(order.discount_price) > 0 ? Number(order.discount_price) : null
    this.openSheet('discount')
  },

  async applyDiscount () {
    await this.s.setOrder({ discount_price: Math.max(0, Number(this.discountAmount) || 0) })
    this.voucherError = null
    this.closeSheet()
  },

  openVoucher () {
    if (this.needsServer()) return
    this.voucherCode = this.order.voucher?.code || ''
    this.voucherError = null
    this.openSheet('voucher')
  },

  get availableVouchers () {
    if (!this.s || this.s.cart.lines.length === 0) return []
    const base = Number(this.totals.voucher_base_price || 0)
    return this.s.vouchers.filter((v) => Number(v.minimal_buying || 0) <= base).slice(0, 20)
  },

  async applyVoucher (code = null) {
    if (this.needsServer()) return
    const value = String(code ?? this.voucherCode).trim()
    this.busy = 'voucher'
    try {
      const result = await this.$wire.checkVoucher(value, this.s.checkoutInput({ voucher: null, discount_price: 0 }))
      if (!result || result.error) {
        this.voucherError = result?.error || this.t('The voucher no longer applies.')
        return
      }
      this.voucherCode = result.voucher.code
      this.voucherError = null
      await this.s.setOrder({ voucher: result.voucher })
      this.closeSheet()
    } finally {
      this.busy = null
    }
  },

  async removeVoucher () {
    await this.s.setOrder({ voucher: null })
    this.voucherCode = ''
    this.voucherError = null
    this.closeSheet()
  },

  openCustomTotal () {
    if (this.needsServer()) return
    this.customTotal = this.order.friend ? Number(this.order.friend.total) : null
    this.friendReason = this.order.friend?.reason || ''
    this.friendErrors = {}
    this.openSheet('custom-total')
  },

  async applyCustomTotal () {
    if (this.needsServer()) return
    this.busy = 'custom-total'
    try {
      const input = this.s.checkoutInput()
      delete input.total_price
      input.friend_price = false
      input.note = this.order.note || null
      const result = await this.$wire.checkCustomTotal(this.customTotal, this.friendReason, input)
      this.friendErrors = result?.errors || {}
      if (result?.friend) {
        await this.s.setOrder({ friend: result.friend })
        this.closeSheet()
      }
    } finally {
      this.busy = null
    }
  },

  async clearCustomTotal () {
    await this.s.setOrder({ friend: null })
    this.customTotal = null
    this.friendReason = ''
    this.friendErrors = {}
    this.closeSheet()
  },

  openNote () {
    this.orderNote = this.order.note || ''
    this.openSheet('note')
  },

  async saveNote () {
    await this.s.setOrder({ note: String(this.orderNote || '').trim().slice(0, 255) })
    this.closeSheet()
  },

  guardPayment (leave = true) {
    if (this.s.cart.lines.length === 0) {
      this.toast(this.t('The cart is empty'), 'danger')
      if (leave) this.navigate(this.urls.pos)
      return false
    }
    const issues = Object.keys(this.issues)
    if (issues.length > 0) {
      this.toast(this.t('Fix the cart first.'), 'danger')
      if (leave) this.navigate(this.urls.cart)
      return false
    }
    if (!this.s.canSell) {
      this.toast(this.t('No shift is open. Opening a shift needs a connection.'), 'danger')
      return false
    }
    return true
  },

  checkout () {
    if (!this.guardPayment(false)) return
    if (this.screen === 'catalog') {
      this.step = 'payment'
      this.syncUrl()
      this.startPayment()
      return
    }
    this.navigate(this.urls.payment)
  },

  get channel () {
    return this.s?.cart.order.channel || 'direct'
  },

  get methods () {
    return this.s.methodsFor(this.channel)
  },

  methodEnabled (method) {
    return !!method && (this.online || !!method.offline)
  },

  kindOf (method) {
    if (!method) return null
    return method.is_credit ? 'credit' : method.type
  },

  get current () {
    return this.methods.find((m) => Number(m.id) === Number(this.methodId)) || null
  },

  get kind () {
    return this.kindOf(this.current)
  },

  get due () {
    return Number(this.totals.amount_due || 0)
  },

  get paidAmount () {
    return Number(this.paid || 0)
  },

  get enough () {
    return this.paidAmount + 0.0001 >= this.due
  },

  get quick () {
    return this.s.settings.features?.quick_amounts ? quickAmounts(this.due, this.s.settings.currency) : []
  },

  get canPay () {
    if (this.sending || !this.current || !this.methodEnabled(this.current)) return false
    if (this.kind === 'cash') return this.enough
    if (this.kind === 'credit') return !!this.order.member_id && !!this.dueDate
    return true
  },

  preferredMethod (wanted = null) {
    const methods = this.methods.filter((m) => this.methodEnabled(m))
    const found = methods.find((m) => Number(m.id) === Number(wanted)) ||
      (this.channel !== 'direct' ? methods.find((m) => m.channel === this.channel) : null) ||
      (methods.length === 1 ? methods[0] : null) ||
      methods.find((m) => m.type === 'cash' && !m.is_credit) ||
      methods[0]
    return found ? found.id : null
  },

  async startPayment () {
    this.payStep = 'choose'
    this.rejection = null
    this.paid = ''
    this.img = 'loading'
    this.started = true
    if (this.channel !== 'direct' && !this.s.channel(this.channel)) await this.s.setOrder({ channel: 'direct' })
    this.methodId = this.preferredMethod(this.methodId)
  },

  async selectChannel (channel) {
    if (channel === this.channel || !this.s.channel(channel)) return
    await this.s.setOrder({ channel })
    this.methodId = this.preferredMethod()
    this.img = 'loading'
  },

  selectMethod (method) {
    if (!this.methodEnabled(method)) return
    if (Number(this.methodId) !== Number(method.id)) {
      this.methodId = method.id
      this.img = 'loading'
    }
  },

  setAmount (amount) {
    this.paid = amount > 0 ? String(Math.ceil(amount)) : ''
  },

  async submit () {
    if (!this.canPay) return
    this.sending = true
    this.seen = JSON.parse(JSON.stringify(this.totals))
    try {
      const outcome = await this.s.checkout(this.methodId, this.paid, this.kind === 'credit' ? this.dueDate : null, this.methods)
      if (outcome.record) {
        this.afterPaid(outcome.record)
      } else if (outcome.rejection) {
        this.payStep = 'rejected'
        this.rejection = outcome.rejection
      } else if (outcome.shift) {
        this.toast(outcome.refused || this.t('The shift was closed. Open a shift to continue selling.'), 'danger')
        this.navigate(this.urls.shift)
      } else if (outcome.refused) {
        this.toast(outcome.refused, 'danger')
      }
    } catch (error) {
      this.toast(error.message, 'danger')
    } finally {
      this.sending = false
    }
  },

  afterPaid (record) {
    this.paid = ''
    rememberSale(record.client_reference)
    if (this.screen === 'catalog') {
      this.saleRef = record.client_reference
      this.step = 'success'
      this.syncUrl()
      return
    }
    this.navigate(this.urls.success.replace('__REF__', encodeURIComponent(record.client_reference)))
  },

  backToCart () {
    if (this.screen === 'catalog') this.closeModal()
    else this.navigate(this.urls.cart)
  },

  closeModal () {
    this.step = 'cart'
    this.saleRef = null
    this.syncUrl()
  },

  syncUrl () {
    if (this.screen !== 'catalog') return
    const url = new URL(window.location.href)
    url.searchParams.delete('pay')
    url.searchParams.delete('sale')
    if (this.step !== 'cart') url.searchParams.set('pay', '1')
    if (this.step === 'success' && this.saleRef) url.searchParams.set('sale', this.saleRef)
    history.replaceState(history.state, '', url.pathname + url.search + url.hash)
  },

  rejectionRows () {
    const seen = this.seen || {}
    const server = this.rejection?.server || {}
    return [
      { label: this.t('Subtotal'), saw: seen.subtotal, actual: server.subtotal, bold: false },
      { label: this.t('Discount per items'), saw: seen.total_discount_per_item, actual: server.total_discount_per_item, bold: false },
      { label: this.t('Discount'), saw: seen.discount_price, actual: server.discount_price, bold: false },
      { label: this.t('Tax (:rate%)', { rate: this.rate(server.tax ?? seen.tax) }), saw: seen.tax_price, actual: server.tax_price, bold: false },
      { label: this.t('Total'), saw: seen.amount_due, actual: server.amount_due, bold: true },
    ]
  },

  get record () {
    return this.saleRef && this.s ? this.s.sale(this.saleRef) : null
  },

  get sale () {
    const record = this.record
    if (record) {
      const stored = record.result?.selling || null
      const totals = record.local.totals
      return {
        id: stored?.id || null,
        code: stored?.code || record.local.number,
        status: record.status,
        is_cash: !!record.local.is_cash,
        is_credit: !!record.local.is_credit,
        payed_money: Number(stored?.payed_money ?? totals.payed_money),
        money_changes: Number(stored?.money_changes ?? totals.money_changes),
        amount_due: Number(stored?.amount_due ?? totals.amount_due),
        method: record.local.method?.name || '',
        cashier: record.local.cashier || '',
        created_at: record.created_at,
        record,
      }
    }
    const server = this.serverSale
    if (server && (String(server.id) === String(this.saleRef) || server.client_reference === this.saleRef)) {
      return { ...server, status: 'synced', record: null }
    }
    return null
  },

  saleTime (sale) {
    if (!sale?.created_at) return ''
    const locale = String(window.lakasirLocale || 'en').replace('_', '-')
    return new Intl.DateTimeFormat(locale, { day: 'numeric', month: 'short', year: 'numeric', hour: '2-digit', minute: '2-digit' }).format(new Date(sale.created_at))
  },

  async print (sale = null) {
    sale = sale || this.sale
    if (!sale) return
    if (sale.id && this.online && typeof window.appPosPrint === 'function') {
      window.appPosPrint('receipt', sale.id)
      return
    }
    if (!sale.record) return
    const how = await printSale(sale.record, { t: (key) => this.t(key), printerSrc: this.s.config.urls.printer })
    if (how === 'printer') this.toast(this.t('Sent to the printer'))
  },

  async printRecord (record) {
    const stored = record.result?.selling
    if (stored?.id && this.online && typeof window.appPosPrint === 'function') {
      window.appPosPrint('receipt', stored.id)
      return
    }
    const how = await printSale(record, { t: (key) => this.t(key), printerSrc: this.s.config.urls.printer })
    if (how === 'printer') this.toast(this.t('Sent to the printer'))
  },

  newSale () {
    if (this.screen === 'catalog') {
      this.closeModal()
      return
    }
    this.navigate(this.urls.pos)
  },

  entryTitle (entry) {
    if (entry.kind === 'cash') return this.t(entry.payload?.type === 'in' ? 'Cash in' : 'Cash out')
    return entry.result?.selling?.code || entry.local.number
  },

  entryAmount (entry) {
    if (entry.kind === 'cash') return (entry.payload?.type === 'in' ? '+' : '-') + this.money(entry.payload?.amount || 0)
    return this.money(entry.result?.selling?.amount_due ?? entry.local.totals.amount_due)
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
    return Object.values(sale.result?.errors || {}).flat()
  },
})
