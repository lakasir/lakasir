/**
 * Mobile app (/app) helpers. Alpine and Livewire come from @livewireScripts.
 *
 * - window.appMoney(n): display-only money format with the shop currency and user locale
 *   (set by the layout as window.lakasirCurrency / window.lakasirLocale).
 * - window.appBackUrl(url) / window.appDialogAnchor(): see ./mobile/navigation.js.
 * - --pos-kb / --pos-vh on <html>: on-screen keyboard height and visible height, so
 *   <x-ui.sheet> sits above the keyboard on phones.
 */
import './mobile/printer.js'
import './mobile/scanner.js'
import './mobile/navigation.js'
import './mobile/offline/index.js'

window.appMoney = (number) => {
  const currency = window.lakasirCurrency || 'IDR'
  const locale = String(window.lakasirLocale || 'en').replace('_', '-')
  const options = { style: 'currency', currency }

  if (currency === 'IDR') {
    options.minimumFractionDigits = 0
    options.maximumFractionDigits = 0
  }

  return new Intl.NumberFormat(locale, options).format(Number(number) || 0)
}

window.appNumber = (number) => new Intl.NumberFormat(String(window.lakasirLocale || 'en').replace('_', '-')).format(Number(number) || 0)

const syncViewport = () => {
  const viewport = window.visualViewport

  if (!viewport) {
    return
  }

  const keyboard = Math.max(0, Math.round(window.innerHeight - viewport.height - viewport.offsetTop))
  document.documentElement.style.setProperty('--pos-kb', keyboard + 'px')
  document.documentElement.style.setProperty('--pos-vh', Math.round(viewport.height) + 'px')
}

if (window.visualViewport && !window.__appViewportBound) {
  window.__appViewportBound = true
  window.visualViewport.addEventListener('resize', syncViewport)
  window.visualViewport.addEventListener('scroll', syncViewport)
  syncViewport()

  document.addEventListener('focusin', (event) => {
    if (window.matchMedia('(min-width: 840px)').matches || !event.target.matches('input, textarea, select')) {
      return
    }

    setTimeout(() => event.target.scrollIntoView({ block: 'nearest' }), 300)
  })
}
