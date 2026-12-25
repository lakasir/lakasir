<div x-data="appPrinterSetting">
  <x-ui.top-bar :title="__('Printer')" :back="route('app.more')" />

  <x-ui.page>
    <x-ui.textarea wire:model="data.header" :label="__('Header')" rows="4" />
    <x-ui.input wire:model="data.name" :label="__('Name')" required />
    <x-ui.select wire:model.live="data.driver" :label="__('Driver')"
      :options="[
          'usb' => 'USB',
          'bluetooth' => 'Bluetooth (BLE)',
          'browser' => __('Browser print dialog'),
      ]"
      :hint="__('Bluetooth works with BLE printers in Chrome or Edge (Android, desktop). Classic Bluetooth printers do not show up in a browser. Browser print dialog uses the printers of this device (Android print service, RawBT, desktop printers) and needs no printer here.')" />
    <x-ui.select wire:model="data.paperWidth" :label="__('Paper width')" :options="['58mm' => '58 mm', '80mm' => '80 mm']"
      :hint="__('Used by POS v2 receipts and shift reports, for the browser print dialog and for USB / Bluetooth.')" />

    @if (($data['driver'] ?? 'usb') !== 'browser')
      <x-ui.input wire:model="data.printer" :label="__('Printer')" readonly required
        :hint="__('Please click the select printer button to choose the connected printer')">
        <x-slot:trailing>
          <x-ui.icon-button icon="heroicon-o-printer" :label="__('Select printer')" @click="fetchDeviceByDriver()" data-test="select-printer" />
        </x-slot:trailing>
      </x-ui.input>
    @endif

    <x-ui.textarea wire:model="data.footer" :label="__('Footer')" rows="4" />

    <x-ui.action-bar>
      <div class="flex flex-1 gap-2">
        <x-ui.button variant="secondary" icon="heroicon-o-printer" class="flex-1" @click="test()">{{ __('Test') }}</x-ui.button>
        <x-ui.button class="flex-1" @click="save()" data-test="save-printer">{{ __('Save') }}</x-ui.button>
      </div>
    </x-ui.action-bar>
  </x-ui.page>
</div>

@script
<script>
  Alpine.data('appPrinterSetting', () => ({
    init() {
      if (localStorage.printer) {
        try {
          $wire.data = { ...$wire.data, ...JSON.parse(localStorage.printer) }
        } catch (e) {}
      }
    },
    notify(message, type = 'success') {
      window.dispatchEvent(new CustomEvent('app-toast', { detail: { message, type } }))
    },
    isBrowser() {
      return $wire.data.driver === 'browser'
    },
    fetchDeviceByDriver() {
      if ($wire.data.driver === 'bluetooth') {
        this.fetchBluetooth()
      }
      if (($wire.data.driver || 'usb') === 'usb') {
        this.fetchUsb()
      }
    },
    async fetchUsb() {
      if (!('usb' in navigator)) {
        this.notify(@js(__('This browser cannot use USB printers.')), 'danger')
        return
      }
      try {
        const device = await navigator.usb.requestDevice({ filters: [] })
        await device.open()
        await device.selectConfiguration(1)
        await device.claimInterface(0)
        $wire.data.printer = device.productName
        $wire.data.printerId = device.vendorId
      } catch (error) {
        console.error(error)
      }
    },
    async fetchBluetooth() {
      if (!('bluetooth' in navigator) || typeof window.Printer === 'undefined') {
        this.notify(@js(__('This browser cannot use Bluetooth. Use Chrome or Edge.')), 'danger')
        return
      }
      try {
        const device = await window.Printer.requestBluetoothPrinter()
        $wire.data.printer = device.name || @js(__('Bluetooth printer'));
        $wire.data.printerId = device.id
      } catch (error) {
        console.error(error)
        if (error.name === 'NotFoundError') return
        this.notify(@js(__('This device is not a supported Bluetooth (BLE) printer.')), 'danger')
      }
    },
    async save() {
      try {
        await $wire.validateInput()
      } catch (e) {
        return
      }
      if ((!this.isBrowser() && !$wire.data.printer) || !$wire.data.name) {
        return
      }
      const data = { ...$wire.data, paperWidth: $wire.data.paperWidth === '80mm' ? '80mm' : '58mm' }
      if (this.isBrowser()) {
        data.printer = null
        data.printerId = null
      }
      localStorage.setItem('printer', JSON.stringify(data))
      this.notify(@js(__('Save success')))
    },
    testBrowser() {
      const esc = (s) => String(s ?? '').replace(/[&<>"]/g, c => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;' })[c])
      const width = $wire.data.paperWidth === '80mm' ? '80mm' : '58mm'
      const line = (l, r) => `<div style="display:flex;justify-content:space-between;gap:2mm"><span>${esc(l)}</span><span>${esc(r)}</span></div>`
      const html = `<!doctype html><html><head><meta charset="utf-8"><style>
          @page { size: ${width} auto; margin: 0; }
          body { margin: 0; width: ${width}; font: 12px/1.35 ui-monospace, Menlo, Consolas, monospace; color: #000; }
          .r { padding: 2mm 3mm; } .c { text-align: center; white-space: pre-line; } hr { border: 0; border-top: 1px dashed #000; }
        </style></head><body><div class="r">
          <div class="c"><b>${esc(@js(__('Test print')))}</b></div>
          ${$wire.data.header ? `<div class="c">${esc($wire.data.header)}</div>` : ''}
          <hr>${line(@js(__('Paper width')), width)}${line('Item', '2 x 10.000')}${line(@js(__('Total')), '20.000')}<hr>
          <div class="c">${esc($wire.data.footer || @js(__('Thank you!')))}</div>
        </div></body></html>`
      const frame = document.createElement('iframe')
      frame.style.cssText = 'position:fixed;width:0;height:0;border:0;'
      document.body.appendChild(frame)
      frame.contentDocument.open()
      frame.contentDocument.write(html)
      frame.contentDocument.close()
      setTimeout(() => {
        frame.contentWindow.focus()
        frame.contentWindow.print()
        setTimeout(() => frame.remove(), 1000)
      }, 100)
    },
    async test() {
      try {
        await $wire.validateInput()
      } catch (e) {
        return
      }
      if (this.isBrowser()) {
        if ($wire.data.name) this.testBrowser()
        return
      }
      if (!$wire.data.printer || !$wire.data.name) {
        return
      }
      if (typeof window.Printer === 'undefined') {
        this.notify(@js(__('The printer driver is not loaded on this page.')), 'danger')
        return
      }
      const money = (n) => window.appMoney(n)
      try {
        const printer = new window.Printer($wire.data.printerId, $wire.data.driver || 'usb')
        let job = printer.font('a').size(1).align('center').text(@js(__('Test print'))).size(0)
        if ($wire.data.header) job = job.text($wire.data.header)
        job = job.align('left')
          .text('-------------------------------')
          .table(['Cashier', 'Nama kasir'])
          .table(['Payment method', 'Cash'])
          .text('-------------------------------')
          .tableCustom([{ text: 'Test 1' }, { text: money(2000) + ' x 1', style: 'B' }])
          .align('right').text(money(2000))
          .text('-------------------------------')
          .tableCustom([{ text: 'Total price', style: 'B' }, { text: money(2000), style: 'B' }])
          .newLine().align('center')
        if ($wire.data.footer) job = job.text($wire.data.footer)
        await job.cut().print()
      } catch (e) {
        console.error(e)
        this.notify(@js(__('Test print failed.')), 'danger')
      }
    },
  }))
</script>
@endscript
