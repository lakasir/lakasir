/**
 * Camera barcode scanner of the mobile app, used by <x-ui.barcode-scanner> (rendered once by the layout).
 *
 * Opens on the window event app-barcode-scan ({ continuous }), reads codes with the native
 * BarcodeDetector API, or with html5-qrcode (bundled, loaded on demand) where the browser has none,
 * and dispatches window event app-barcode-scanned { code } per code. Single scans close the sheet and reopen
 * the sheet that was open before (a form sheet with a scan button) before the event is dispatched;
 * continuous scans (POS) keep it open and ignore the same code for two seconds.
 */
const FORMATS = ['ean_13', 'ean_8', 'upc_a', 'upc_e', 'code_128', 'code_39', 'code_93', 'codabar', 'itf', 'qr_code']

const nativeDetector = async () => {
  if (!('BarcodeDetector' in window)) return null

  try {
    const supported = await window.BarcodeDetector.getSupportedFormats()
    const formats = FORMATS.filter((format) => supported.includes(format))

    return formats.length ? new window.BarcodeDetector({ formats }) : null
  } catch (e) {
    return null
  }
}

export const barcodeScanner = (sheetName = 'barcode-scanner') => {
  let stream = null
  let fallback = null
  let timer = null

  return {
    error: null,
    starting: false,
    continuous: false,
    returnTo: null,
    usingFallback: false,
    lastCode: null,
    lastAt: 0,

    init() {
      this.$watch('sheet', (value) => (value === sheetName ? this.start() : this.stop()))
    },

    destroy() {
      this.stop()
    },

    open(detail) {
      const options = Array.isArray(detail) ? detail[0] : detail
      this.continuous = Boolean(options && options.continuous)
      this.lastCode = null
      this.returnTo = this.sheet !== sheetName ? this.sheet : this.returnTo
      this.sheet = sheetName
    },

    async start() {
      this.stop()
      this.error = null
      this.starting = true

      try {
        const detector = await nativeDetector()
        if (detector) await this.startNative(detector)
        else await this.startFallback()
      } catch (e) {
        this.fail(e)
      } finally {
        this.starting = false
      }

      if (this.sheet !== sheetName) this.stop()
    },

    async startNative(detector) {
      if (!navigator.mediaDevices?.getUserMedia) throw new Error('NotFoundError')

      stream = await navigator.mediaDevices.getUserMedia({ video: { facingMode: 'environment' }, audio: false })
      const video = this.$refs.video
      video.srcObject = stream
      await video.play()

      const tick = async () => {
        if (!stream) return
        try {
          const codes = await detector.detect(video)
          if (codes.length && codes[0].rawValue) this.found(codes[0].rawValue)
        } catch (e) {}
        if (stream) timer = setTimeout(tick, 150)
      }
      tick()
    },

    async startFallback() {
      let Html5Qrcode

      try {
        Html5Qrcode = (await import('html5-qrcode')).Html5Qrcode
      } catch (e) {
        this.error = this.$el.dataset.loadError
        return
      }

      this.usingFallback = true
      await this.$nextTick()
      fallback = new Html5Qrcode(this.$refs.fallback.id, { verbose: false })
      await fallback.start(
        { facingMode: 'environment' },
        { fps: 10, qrbox: { width: 260, height: 160 } },
        (code) => this.found(code),
        () => {},
      )
    },

    stop() {
      clearTimeout(timer)
      timer = null

      if (stream) {
        stream.getTracks().forEach((track) => track.stop())
        stream = null
        if (this.$refs.video) this.$refs.video.srcObject = null
      }

      if (fallback) {
        const scanner = fallback
        fallback = null
        if (scanner.isScanning)
          scanner
            .stop()
            .catch(() => {})
            .finally(() => scanner.clear())
      }
      this.usingFallback = false
    },

    fail(e) {
      const text = String((e && e.name) || e)
      this.error = /NotAllowed|Permission|Security/i.test(text)
        ? this.$el.dataset.deniedError
        : this.$el.dataset.cameraError
    },

    found(raw) {
      const code = String(raw).trim()
      const now = Date.now()
      if (code === '' || (code === this.lastCode && now - this.lastAt < 2000)) return

      this.lastCode = code
      this.lastAt = now
      if (navigator.vibrate) navigator.vibrate(80)

      if (!this.continuous) {
        this.sheet = this.returnTo
        this.returnTo = null
      }

      window.dispatchEvent(new CustomEvent('app-barcode-scanned', { detail: { code } }))
    },
  }
}

const register = () => window.Alpine.data('appBarcodeScanner', barcodeScanner)

document.addEventListener('alpine:init', register)
if (window.Alpine) register()
