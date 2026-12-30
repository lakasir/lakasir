/**
 * The rules of one queued sale or cash movement, shared by the page (store.js) and the service worker
 * (resources/views/mobile/offline/sw.blade.php inlines this file, so it has no imports and only
 * "export const" declarations).
 *
 * A row is sent under its client_reference until the server gives a clear answer. verdict() decides what
 * an answer means: only JSON the app itself writes is clear. Anything else (5xx, an HTML page, a cut
 * connection) is unclear: the server may have stored it, so the row stays and the same reference is sent
 * again. After MAX_FAILURES unclear answers it stops and waits for the cashier (rejected, uncertain). No
 * network and a server that is down (429, 503) say nothing about the row and are not counted.
 */
export const STALE_AFTER = 60 * 1000
export const MAX_FAILURES = 10
export const OPEN_STATUSES = ['pending', 'syncing', 'held', 'rejected']

export const verdict = (status, body) => {
  if (status === 401 || status === 419) return 'auth'
  if (status === 429 || status === 503) return 'down'
  if (!body || typeof body !== 'object') return 'unclear'
  if ((status === 200 || status === 201) && (body.selling?.id || body.movement?.id)) return 'stored'
  if (status === 409 && body.status === 'scope') return 'scope'
  if (status === 409 && (body.status === 'held' || body.status === 'shift')) return 'held'
  if ((status === 403 && body.status === 'forbidden') || (status === 422 && (body.status || body.errors))) return 'refused'
  return 'unclear'
}

/**
 * A sale paid online is replayed through the online checkout, with its voucher, friend price and credit.
 * Rows from before the online flag: only an online payment can carry one of these.
 */
export const startedOnline = (row) => row.kind !== 'cash' &&
  (row.online ?? !!(row.payload?.input?.voucher || row.payload?.input?.friend_price || row.local?.is_credit))

export const requestOf = (row, urls, scope, replay = true) => ({
  url: row.kind === 'cash' ? urls.cashMovements : (startedOnline(row) ? urls.checkout : urls.sync),
  body: { ...row.payload, scope, replay, sent_at: new Date().toISOString() },
})

export const needsReview = (row) => row.status === 'synced' && !row.acknowledged && (row.result?.differences || []).length > 0

/** The server may hold this sale although no answer said so. Rows from before the flag: any that was sent. */
export const maybeStored = (row) => row.uncertain ?? (['pending', 'syncing'].includes(row.status) && !!row.last_attempt_at)

const sinceAttempt = (row, now) => Math.abs(now - Date.parse(row.last_attempt_at || row.created_at))

export const isStale = (row, now = Date.now()) => row.status === 'syncing' && sinceAttempt(row, now) > STALE_AFTER

export const isDue = (row, now = Date.now()) => {
  if (row.status === 'held') return sinceAttempt(row, now) >= 60 * 1000
  if (row.failures > 0) return sinceAttempt(row, now) >= Math.min(20 * 1000 * 2 ** (row.failures - 1), 10 * 60 * 1000)
  return true
}

export const begun = (row, now = Date.now()) => ({
  ...row,
  status: 'syncing',
  attempts: (row.attempts || 0) + 1,
  last_attempt_at: new Date(now).toISOString(),
  sent_before: maybeStored(row),
  uncertain: true,
})

/**
 * Take a row to send it, null when it is gone, answered or being sent. alone: the caller holds the row's
 * web lock, so a row still marked syncing was left by a page that is closed.
 */
export const claimed = (row, now = Date.now(), alone = false) => (
  ['pending', 'held'].includes(row.status) || (row.status === 'syncing' && (alone || isStale(row, now))) ? begun(row, now) : null
)

export const answered = (row, { outcome, status, body }, now = Date.now()) => {
  if (outcome === 'stored') return { ...row, status: 'synced', synced_at: new Date(now).toISOString(), result: body, uncertain: false }
  if (outcome === 'refused' || outcome === 'held') return { ...row, status: outcome === 'held' ? 'held' : 'rejected', result: body, failures: 0, uncertain: false }
  if (outcome === 'auth' || outcome === 'scope') return { ...row, status: 'pending', uncertain: row.sent_before }
  if (outcome === 'network' || outcome === 'down') return { ...row, status: 'pending' }

  const failures = (row.failures || 0) + 1
  return { ...row, failures, status: failures >= MAX_FAILURES ? 'rejected' : 'pending', result: { unclear: true, http: status } }
}
