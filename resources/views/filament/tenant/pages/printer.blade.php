<x-filament-panels::page>
  <div x-data="printer">
    <x-filament-panels::form
      x-ref="printerForm"
      id="form"
      wire:key="{{ 'forms.' . $this->getFormStatePath() }}">
      {{ $this->form }}

    <x-filament-panels::form.actions
      :actions="$this->getCachedFormActions()"
      :full-width="$this->hasFullWidthFormActions()"
      />
    </x-filament-panels::form>
  </div>
</x-filament-panels::page>
@script()
  <script>
    Alpine.data('printer', () => ({
      init() {
        if(localStorage.printer) {
          const printer = JSON.parse(localStorage.printer);
          $wire.data = {
            ...printer
          }
        }
      },
      fetchDeviceByDriver() {
        if($wire.data.driver == 'bluetooth') {
          this.fetchBluetooth();
        }
        if(($wire.data.driver || 'usb') == 'usb') {
          this.fetchTheUsb();
        }
      },
      async fetchTheUsb() {
        let selectedDevice = null;
        try {
          selectedDevice = await navigator.usb.requestDevice({ filters: [] });
          await selectedDevice.open();
          await selectedDevice.selectConfiguration(1);
          await selectedDevice.claimInterface(0);
          $wire.data.printer = selectedDevice.productName;
          $wire.data.printerId = selectedDevice.vendorId;
          console.log('USB printer selected:', selectedDevice.productName);
        } catch (error) {
          console.error(error);
        }
      },
      async fetchBluetooth() {
        if (!('bluetooth' in navigator)) {
          new FilamentNotification()
            .title(@js(__('This browser cannot use Bluetooth. Use Chrome or Edge.')))
            .danger()
            .send();
          return;
        }
        try {
          const device = await Printer.requestBluetoothPrinter();
          $wire.data.printer = device.name || @js(__('Bluetooth printer'));
          $wire.data.printerId = device.id;
        } catch (error) {
          console.error(error);
          if (error.name === 'NotFoundError') return; // chooser closed
          new FilamentNotification()
            .title(@js(__('This device is not a supported Bluetooth (BLE) printer.')))
            .danger()
            .send();
        }
      },
      isBrowser() {
        return $wire.data.driver === 'browser';
      },
      save() {
        $wire.validateInput();
        if((!this.isBrowser() && !$wire.data.printer) || !$wire.data.name) {
          return;
        }
        const data = { ...$wire.data, paperWidth: $wire.data.paperWidth === '80mm' ? '80mm' : '58mm' };
        if (this.isBrowser()) {
          // No device: the cashier prints with the browser dialog.
          data.printer = null;
          data.printerId = null;
        }
        localStorage.setItem("printer", JSON.stringify(data))

        new FilamentNotification()
          .title('@lang('Save success')')
          .success()
          .send()
      },
      // Browser print dialog: print a sample receipt at the chosen width from a hidden frame.
      testBrowser() {
        const esc = (s) => String(s ?? '').replace(/[&<>"]/g, c => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;' })[c]);
        const width = $wire.data.paperWidth === '80mm' ? '80mm' : '58mm';
        const line = (l, r) => `<div style="display:flex;justify-content:space-between;gap:2mm"><span>${esc(l)}</span><span>${esc(r)}</span></div>`;
        const html = `<!doctype html><html><head><meta charset="utf-8"><style>
            @page { size: ${width} auto; margin: 0; }
            body { margin: 0; width: ${width}; font: 12px/1.35 ui-monospace, Menlo, Consolas, monospace; color: #000; }
            .r { padding: 2mm 3mm; } .c { text-align: center; white-space: pre-line; } hr { border: 0; border-top: 1px dashed #000; }
          </style></head><body><div class="r">
            <div class="c"><b>${esc(@js(__('Test print')))}</b></div>
            ${$wire.data.header ? `<div class="c">${esc($wire.data.header)}</div>` : ''}
            <hr>${line(@js(__('Paper width')), width)}${line('Item', '2 x 10.000')}${line(@js(__('Total')), '20.000')}<hr>
            <div class="c">${esc($wire.data.footer || @js(__('Thank you!')))}</div>
          </div></body></html>`;
        const frame = document.createElement('iframe');
        frame.style.cssText = 'position:fixed;width:0;height:0;border:0;';
        document.body.appendChild(frame);
        frame.contentDocument.open();
        frame.contentDocument.write(html);
        frame.contentDocument.close();
        setTimeout(() => {
          frame.contentWindow.focus();
          frame.contentWindow.print();
          setTimeout(() => frame.remove(), 1000);
        }, 100);
      },
      async test() {
        $wire.validateInput();
        if (this.isBrowser()) {
          if ($wire.data.name) this.testBrowser();
          return;
        }
        if(!$wire.data.printer || !$wire.data.name) {
          return;
        }
        try {
          const printer = new Printer($wire.data.printerId, $wire.data.driver || 'usb');
          printerAction = printer.font('a')
            .size(1)
            .align('center')
            .text('Toko Mitra Susu')
            .size(0)
            .text('Jl. cipinang raya no 156');

          if($wire.data.header != undefined) {
            printerAction
              .text($wire.data.header);
          }

          printerAction.align('left')
            .text('-------------------------------')
            .table(['Cashier', 'Nama kasir'])
            .table(['Payment method', 'Cash'])
            .text('-------------------------------')
            .tableCustom([
              { text: 'Test 1'},
              { text: moneyFormat(2000) + ' x 1', style: 'B'}
            ])
            .align('right')
            .text(moneyFormat(2000))
            .tableCustom([
              { text: 'Test 2'},
              { text: moneyFormat(5000) + ' x 1', style: 'B'}
            ])
            .align('right')
            .text(moneyFormat(2000))
            .text('-------------------------------')
            .tableCustom([
              { text: 'Subtotal', style: 'B'},
              { text: moneyFormat(5000) + ' x 1', style: 'B'}
            ])
            .tableCustom([
              { text: 'Tax', style: 'B'},
              { text: moneyFormat(5000) + ' x 1', style: 'B'}
            ])
            .tableCustom([
              { text: 'Total price', style: 'B'},
              { text: moneyFormat(5000) + ' x 1', style: 'B'}
            ])
            .newLine()
            .align('center');
          if($wire.data.footer != undefined) {
            printerAction
              .text($wire.data.footer);
          }
          await printerAction.cut()
            .print();
        } catch (e) {
          console.error(e)
        }
      }
    }))
  </script>
@endscript
