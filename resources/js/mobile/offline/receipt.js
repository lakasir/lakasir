/**
 * Receipts of queued sales, printed without the server: ESC/POS rows in the same shape
 * as PosReceipts::escposReceipt() sent through public/js/app/printer.js when a USB or
 * Bluetooth printer is set (localStorage.printer), otherwise the browser print dialog
 * on #pos-print-area (pos.css prints only that element).
 */
const money = (value) => (window.appMoney ? window.appMoney(value) : String(value))
const qty = (value) => {
  const n = Number(value) || 0
  return Number.isInteger(n) ? String(n) : String(Number(n.toFixed(2)))
}

const escapeHtml = (value) => String(value ?? '').replace(/[&<>"']/g, (c) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]))

export const receiptRows = (sale, t) => {
  const local = sale.local
  const totals = local.totals
  const code = sale.result?.selling?.code || local.number
  const rows = [{ t: 'title', text: local.shop?.name || '' }]

  if (local.shop?.location) rows.push({ t: 'center', text: local.shop.location })
  rows.push({ t: 'header' }, { t: 'rule' })
  rows.push({ t: 'pair', left: t('Code'), right: code })
  rows.push({ t: 'pair', left: t('Date'), right: new Date(sale.created_at).toLocaleString() })
  if (local.cashier) rows.push({ t: 'pair', left: t('Cashier'), right: local.cashier })
  if (local.table) rows.push({ t: 'pair', left: t('Table'), right: String(local.table) })
  if (local.member) rows.push({ t: 'pair', left: t('Member'), right: local.member })
  rows.push({ t: 'rule' })

  for (const line of local.lines) {
    rows.push({ t: 'text', text: line.name })
    rows.push({ t: 'pair', left: '  ' + qty(line.qty) + ' x ' + money(line.price / Math.max(Number(line.qty), 0.0001)), right: money(line.price) })
    if (line.note) rows.push({ t: 'text', text: '  * ' + line.note })
    if (Number(line.discount) > 0) rows.push({ t: 'pair', left: '  ' + t('Discount'), right: '-' + money(line.discount) })
  }

  rows.push({ t: 'rule' })
  rows.push({ t: 'pair', left: t('Subtotal'), right: money(totals.subtotal) })
  if (totals.discount_price > 0) rows.push({ t: 'pair', left: t('Discount'), right: '-' + money(totals.discount_price) })
  if (totals.tax_price > 0) rows.push({ t: 'pair', left: t('Tax') + ' ' + qty(totals.tax) + '%', right: money(totals.tax_price) })
  rows.push({ t: 'pair', left: t('Total'), right: money(totals.amount_due) })
  rows.push({ t: 'rule' })
  rows.push({ t: 'pair', left: local.method.name, right: money(totals.payed_money) })
  if (local.is_cash) rows.push({ t: 'pair', left: t('Change'), right: money(totals.money_changes) })
  if (sale.status !== 'synced') {
    rows.push({ t: 'rule' })
    rows.push({ t: 'center', text: t('Offline sale, not sent yet') })
  }
  rows.push({ t: 'footer' })

  return rows
}

const receiptHtml = (rows, footer) => rows.map((row) => {
  switch (row.t) {
    case 'title': return '<div style="text-align:center;font-weight:700;font-size:1.1em">' + escapeHtml(row.text) + '</div>'
    case 'center': return '<div style="text-align:center">' + escapeHtml(row.text) + '</div>'
    case 'rule': return '<div style="border-top:1px dashed #000;margin:2mm 0"></div>'
    case 'pair': return '<div style="display:flex;justify-content:space-between;gap:2mm"><span>' + escapeHtml(row.left) + '</span><span>' + escapeHtml(row.right) + '</span></div>'
    case 'footer': return '<div style="text-align:center;margin-top:2mm">' + escapeHtml(footer) + '</div>'
    case 'header': return ''
    default: return '<div>' + escapeHtml(row.text) + '</div>'
  }
}).join('')

const printerConfig = () => {
  try {
    return JSON.parse(localStorage.getItem('printer') || 'null')
  } catch (e) {
    return null
  }
}

const paperWidth = (cfg) => (cfg && (cfg.paperWidth === '58mm' || cfg.paperWidth === '80mm'))
  ? cfg.paperWidth
  : (localStorage.getItem('pos.paperWidth') === '80mm' ? '80mm' : '58mm')

const loadPrinter = (src) => new Promise((resolve) => {
  if (typeof Printer === 'function') return resolve(true)
  const script = document.createElement('script')
  script.src = src
  script.onload = () => resolve(typeof Printer === 'function')
  script.onerror = () => resolve(false)
  document.head.appendChild(script)
})

const directPrint = async (cfg, rows, footer) => {
  const driver = cfg.driver === 'bluetooth' ? 'bluetooth' : 'usb'
  if (!(driver in navigator)) return false
  if (driver === 'bluetooth' && !(await Printer.bluetoothCharacteristic(cfg.printerId))) return false
  if (driver === 'usb' && !(await navigator.usb.getDevices()).some((d) => d.vendorId === cfg.printerId)) return false

  const width = paperWidth(cfg) === '80mm' ? 48 : 32
  const ascii = (s) => String(s ?? '').normalize('NFKD').replace(/[\u0300-\u036f]/g, '')
    .replace(/[\u00a0\u2000-\u200b\u202f]/g, ' ').replace(/[^\x20-\x7e\n]/g, '')
  const p = new Printer(cfg.printerId, driver).font('a')
  p.lineWidth = width
  const pair = (left, right) => {
    if (left.length + 1 + right.length <= width) p.text(left + ' '.repeat(width - left.length - right.length) + right)
    else p.text(left).align('right').text(right).align('left')
  }

  rows.forEach((row) => {
    switch (row.t) {
      case 'title': p.align('center').size(1, 0).text(ascii(row.text)).size(0, 0).align('left'); break
      case 'center': p.align('center').text(ascii(row.text)).align('left'); break
      case 'header': if (cfg.header) p.align('center').text(ascii(cfg.header)).align('left'); break
      case 'footer': p.align('center').text(ascii(cfg.footer || footer)).align('left'); break
      case 'rule': p.text('-'.repeat(width)); break
      case 'pair': pair(ascii(row.left), ascii(row.right)); break
      default: p.text(ascii(row.text))
    }
  })

  return await p.cut().print()
}

export const printSale = async (sale, { t, printerSrc }) => {
  const rows = receiptRows(sale, t)
  const footer = t('Thank you!')
  const cfg = printerConfig()

  if (cfg && cfg.printerId && cfg.driver !== 'browser') {
    try {
      if (await loadPrinter(printerSrc) && await directPrint(cfg, rows, footer)) return 'printer'
    } catch (error) {
      console.error(error)
    }
  }

  let area = document.getElementById('pos-print-area')
  const created = !area
  if (created) {
    area = document.createElement('div')
    area.id = 'pos-print-area'
    document.body.appendChild(area)
  }
  const previous = area.innerHTML
  area.style.setProperty('--pos-paper-width', paperWidth(cfg))
  area.innerHTML = '<div style="background:#fff;color:#000;padding:2mm 3mm;font-size:12px">' + receiptHtml(rows, footer) + '</div>'

  await new Promise((resolve) => setTimeout(resolve, 50))
  window.print()

  if (created) area.remove()
  else area.innerHTML = previous

  return 'browser'
}
