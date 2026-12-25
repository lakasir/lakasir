import { appPos } from './pos.js'

/**
 * Alpine.data('appCash', (options) => …): cash in / out of the open shift (app.shift.movement),
 * local-first like the cashier (it extends appPos, so the outbox sheet works here too). Renders the
 * shift's movements and the till from Alpine.store('appOffline') (snapshot + outbox) and records
 * through store.moveCash(): sent now while online, queued in the outbox offline.
 *
 * options: { urls: { pos, shift } }.
 */
export const appCash = (options = {}) => {
  const component = appPos('cash', options)

  Object.defineProperties(component, Object.getOwnPropertyDescriptors({
    type: 'out',
    amount: null,
    reason: '',
    saving: false,

    init () {},

    get hasShift () {
      return !!this.s?.shift?.id
    },

    get canSave () {
      return this.ready && this.hasShift && !this.saving && Number(this.amount) > 0 && String(this.reason || '').trim() !== ''
    },

    get movements () {
      return this.ready ? this.s.movements : []
    },

    get till () {
      return this.ready ? this.s.till : null
    },

    movementSubtitle (movement) {
      const time = movement.created_at ? this.saleTime(movement) : ''
      return movement.status && movement.status !== 'synced' ? time + ' · ' + this.statusLabel(movement.status) : time
    },

    async save () {
      if (!this.canSave) return
      this.saving = true
      try {
        const outcome = await this.s.moveCash(this.type, this.amount, this.reason)
        if (outcome.refused) {
          this.toast(outcome.refused, 'danger')
          return
        }
        this.amount = null
        this.reason = ''
        window.dispatchEvent(new CustomEvent('app-keypad-open', { detail: null }))
        this.toast(outcome.record.status === 'synced' ? this.t('Cash movement recorded') : this.t('Cash movement saved on this device'))
      } finally {
        this.saving = false
      }
    },
  }))

  return component
}
