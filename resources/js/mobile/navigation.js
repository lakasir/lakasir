/**
 * Back links and toasts of the mobile app (/app).
 *
 * - window.appBackUrl(url): the back arrow of a detail screen points at its list (route('app.x.index')). When the
 *   user came from that list in this tab, the list URL is returned with the query it had (?q=, ?f[], tabs), so the
 *   list reopens with the same search and filters. The last URL of every page is kept in sessionStorage
 *   (key app-last-urls) when it is left; a page's entry is dropped as soon as the user navigates outside it and its
 *   sub-pages (/app/purchasings keeps /app/purchasings/5, /app/purchasings/5/edit), so a list reached from another
 *   module falls back to the plain route.
 * - window.appDialogAnchor(): rect under the header of the open dialog (x-ui.sheet, POS payment modal), so toasts
 *   are shown inside it instead of over its header or footer. Null when no dialog is open, or on phones when the
 *   bottom sheet does not reach the toast area.
 */
const STORAGE_KEY = 'app-last-urls'

const readUrls = () => {
  try {
    return JSON.parse(window.sessionStorage.getItem(STORAGE_KEY) || '{}') || {}
  } catch (e) {
    return {}
  }
}

const writeUrls = (urls) => {
  try {
    window.sessionStorage.setItem(STORAGE_KEY, JSON.stringify(urls))
  } catch (e) {}
}

const inside = (path, base) => path === base || path.startsWith(base.replace(/\/$/, '') + '/')

export const rememberCurrentUrl = () => {
  const urls = readUrls()
  urls[window.location.pathname] = window.location.pathname + window.location.search
  writeUrls(urls)
}

export const forgetLeftUrls = () => {
  const path = window.location.pathname
  const urls = readUrls()
  const kept = Object.fromEntries(Object.entries(urls).filter(([base]) => inside(path, base)))
  writeUrls(kept)
}

export const backUrl = (url) => {
  if (!url) return url

  let target
  try {
    target = new URL(url, window.location.origin)
  } catch (e) {
    return url
  }

  if (target.origin !== window.location.origin || target.search !== '' || target.pathname === window.location.pathname) return url

  const remembered = readUrls()[target.pathname]
  if (!remembered || !remembered.startsWith(target.pathname + '?')) return url
  if (!inside(window.location.pathname, target.pathname)) return url

  return target.origin + remembered
}

export const dialogAnchor = () => {
  const panels = [...document.querySelectorAll('[data-app-dialog-panel]')].filter((panel) => panel.getClientRects().length > 0)
  const panel = panels[panels.length - 1]
  if (!panel) return null

  const rect = panel.getBoundingClientRect()
  if (rect.width === 0 || rect.height === 0) return null

  const wide = window.matchMedia('(min-width: 840px)').matches
  const topbar = document.querySelector('[data-test="app-topbar"]')?.getBoundingClientRect().bottom ?? 0
  if (!wide && rect.top > topbar + 80) return null

  const header = panel.querySelector('[data-app-dialog-header]')
  const headerBottom = header ? header.getBoundingClientRect().bottom : rect.top
  const inset = 12

  return {
    top: Math.round(Math.max(rect.top, headerBottom) + 8),
    left: Math.round(rect.left + inset),
    width: Math.round(rect.width - inset * 2),
  }
}

window.appBackUrl = backUrl
window.appDialogAnchor = dialogAnchor

if (!window.__appNavigationBound) {
  window.__appNavigationBound = true
  document.addEventListener('livewire:navigating', rememberCurrentUrl)
  document.addEventListener('livewire:navigated', forgetLeftUrls)
  window.addEventListener('pagehide', rememberCurrentUrl)
}
