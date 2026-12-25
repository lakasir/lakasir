import { readFileSync } from 'node:fs'
import { calculate, channelFeeOf, issues } from '../../../../resources/js/mobile/offline/calc.js'

const { cases, products, settings, channels } = JSON.parse(readFileSync(0, 'utf8'))
const byId = new Map(products.map((product) => [Number(product.id), product]))

const results = cases.map(({ input, extra }) => {
  const options = extra.snapshotFee ? { ...extra, fee: channelFeeOf(channels, input.channel) } : extra
  const totals = calculate(input, byId, settings, options)
  return { ...totals, issues: issues(totals, input) }
})

process.stdout.write(JSON.stringify(results))
