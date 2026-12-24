/**
 * SellingService::calculate() for the cases the offline till supports: direct channel,
 * product or price-unit prices, line discounts, order discount, the store tax. Voucher,
 * friend price and delivery fees are online-only and never reach this code. Same order
 * of operations as PHP, so the doubles come out the same; tax is rounded like round(x, 2).
 */
export const round2 = (value) => {
  const sign = value < 0 ? -1 : 1
  return sign * Math.round(Math.abs(value) * 100 * (1 + Number.EPSILON)) / 100
}

export const unitOf = (product, priceUnitId) => {
  if (!product || priceUnitId === null || priceUnitId === undefined || priceUnitId === '') return null
  return (product.price_units || []).find((unit) => Number(unit.id) === Number(priceUnitId)) || null
}

export const calculate = (input, productsById, settings) => {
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

  const discountPrice = Number(input.discount_price || 0)
  const taxRate = Number(settings?.tax_rate || 0)
  const taxable = Math.max(0, subtotal - totalDiscountPerItem - discountPrice)
  const taxPrice = round2(taxable * taxRate / 100)
  const totalPrice = subtotal + taxPrice
  const amountDue = taxable + taxPrice
  const payedMoney = Number(input.payed_money || 0)

  return {
    products,
    subtotal,
    total_discount_per_item: totalDiscountPerItem,
    discount_price: discountPrice,
    tax: taxRate,
    tax_price: taxPrice,
    total_price: totalPrice,
    total_qty: products.reduce((sum, p) => sum + Number(p.qty), 0),
    amount_due: amountDue,
    payed_money: payedMoney,
    money_changes: payedMoney - amountDue,
    payment_method_id: input.payment_method_id ?? null,
    channel: 'direct',
  }
}

export const issues = (totals) => {
  const found = {}

  totals.products.forEach((line, i) => {
    if (Number(line.discount_price) > Number(line.price)) found['lines.' + i] = 'line_discount'
  })

  if (totals.subtotal < totals.total_discount_per_item + totals.discount_price) {
    found.discount_price = 'order_discount'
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
