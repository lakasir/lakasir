/**
 * SellingService::calculate() in the browser, so the cashier shows the same totals online and
 * offline: product or price-unit prices, line discounts, order discount, a voucher (its definition
 * comes from the server check), the store tax, friend price and the delivery channel fee (its
 * percent / fixed / VAT come from the snapshot channels, see channelFeeOf). Same
 * order of operations as PHP, so the doubles come out the same; money is rounded like round(x, 2).
 *
 * extra: { voucher: {code, type, nominal, minimal_buying} | null, fee: {percent, fixed, ppn} | null,
 * credit: bool }.
 */
export const round2 = (value) => {
  const sign = value < 0 ? -1 : 1
  return sign * Math.round(Math.abs(value) * 100 * (1 + Number.EPSILON)) / 100
}

export const unitOf = (product, priceUnitId) => {
  if (!product || priceUnitId === null || priceUnitId === undefined || priceUnitId === '') return null
  return (product.price_units || []).find((unit) => Number(unit.id) === Number(priceUnitId)) || null
}

export const voucherDiscount = (voucher, base) => {
  if (!voucher) return 0
  if (voucher.type === 'percentage') return base * Number(voucher.nominal) / 100
  if (voucher.type === 'flat') return Number(voucher.nominal)
  return 0
}

export const channelFee = (channel, base, fee) => {
  if (!channel || channel === 'direct' || !fee) return 0
  return round2(base * Number(fee.percent || 0) / 100 * (1 + Number(fee.ppn || 0) / 100) + Number(fee.fixed || 0))
}

export const channelOf = (channels, channel) => (channels || []).find((c) => c.value === (channel || 'direct')) || null

export const channelFeeOf = (channels, channel) => {
  const found = channelOf(channels, channel)
  return found && found.delivery ? found.fee : null
}

export const calculate = (input, productsById, settings, extra = {}) => {
  const products = []
  let subtotal = 0
  let totalDiscountPerItem = 0

  for (const line of input.products || []) {
    const product = productsById.get(Number(line.product_id))
    if (!product) throw new Error('missing product ' + line.product_id)
    const qty = Number(line.qty)
    const unit = unitOf(product, line.price_unit_id)
    const price = unit ? Number(unit.selling_price) * qty : Number(product.selling_price) * qty
    const discount = Number(line.discount_price || 0)

    products.push({
      product_id: product.id,
      qty: line.qty,
      price,
      discount_price: discount,
      price_unit_id: unit ? unit.id : null,
      note: line.note ?? null,
    })

    subtotal += price
    totalDiscountPerItem += discount
  }

  let discountPrice = Number(input.discount_price || 0)
  const voucherBasePrice = subtotal - totalDiscountPerItem
  let voucherApplied = false
  const voucher = extra.voucher || null
  if (input.voucher && voucher && String(voucher.code) === String(input.voucher) && Number(voucher.minimal_buying || 0) <= voucherBasePrice) {
    discountPrice = Math.min(voucherDiscount(voucher, voucherBasePrice), voucherBasePrice)
    voucherApplied = true
  }

  const taxRate = Number(settings?.tax_rate || 0)
  const taxable = Math.max(0, subtotal - totalDiscountPerItem - discountPrice)
  const taxPrice = round2(taxable * taxRate / 100)
  const totalPrice = subtotal + taxPrice
  let amountDue = taxable + taxPrice
  const normalAmountDue = amountDue

  const friendPrice = !!input.friend_price
  if (friendPrice && input.total_price !== undefined && input.total_price !== null && input.total_price !== '' && !isNaN(Number(input.total_price))) {
    discountPrice += amountDue - Number(input.total_price)
    amountDue = Number(input.total_price)
  }

  const channel = input.channel || 'direct'
  const delivery = channel !== 'direct'
  const payedMoney = Number(input.payed_money || 0)

  return {
    products,
    subtotal,
    total_discount_per_item: totalDiscountPerItem,
    discount_price: discountPrice,
    voucher_applied: voucherApplied,
    voucher_base_price: voucherBasePrice,
    tax: taxRate,
    tax_price: taxPrice,
    total_price: totalPrice,
    total_qty: products.reduce((sum, p) => sum + Number(p.qty), 0),
    normal_amount_due: normalAmountDue,
    amount_due: amountDue,
    payed_money: payedMoney,
    money_changes: extra.credit ? 0 : payedMoney - amountDue,
    payment_method_id: input.payment_method_id ?? null,
    friend_price: friendPrice,
    channel,
    fee: delivery ? channelFee(channel, normalAmountDue, extra.fee) : 0,
    fee_percent: delivery ? Number(extra.fee?.percent || 0) : 0,
  }
}

export const issues = (totals, input = {}) => {
  const found = {}

  totals.products.forEach((line, i) => {
    if (Number(line.discount_price) > Number(line.price)) found['lines.' + i] = 'line_discount'
  })

  if (input.voucher && !totals.voucher_applied) found.voucher = 'voucher'

  if (!totals.friend_price && totals.subtotal < totals.total_discount_per_item + totals.discount_price) {
    found.discount_price = 'order_discount'
  }

  if (totals.friend_price) {
    const custom = Number(input.total_price || 0)
    if (!(custom > 0)) found.custom_total = 'custom_total_zero'
    else if (custom > totals.normal_amount_due) found.custom_total = 'custom_total_high'
  }

  return found
}

export const quickAmounts = (due, currency, max = 6) => {
  if (!(due > 0)) return []

  const notes = String(currency || 'IDR').toUpperCase() === 'IDR'
    ? [1000, 2000, 5000, 10000, 20000, 50000, 100000]
    : [1, 2, 5, 10, 20, 50, 100]
  const exact = Math.ceil(due)
  const amounts = [exact]

  for (const note of notes) {
    const next = Math.ceil(exact / note) * note
    if (next > exact) amounts.push(next)
  }

  return [...new Set(amounts)].sort((a, b) => a - b).slice(0, max)
}

export const uuid = () => {
  if (crypto?.randomUUID) return crypto.randomUUID()
  const bytes = crypto.getRandomValues(new Uint8Array(16))
  bytes[6] = (bytes[6] & 0x0f) | 0x40
  bytes[8] = (bytes[8] & 0x3f) | 0x80
  const hex = [...bytes].map((b) => b.toString(16).padStart(2, '0')).join('')
  return hex.slice(0, 8) + '-' + hex.slice(8, 12) + '-' + hex.slice(12, 16) + '-' + hex.slice(16, 20) + '-' + hex.slice(20)
}
