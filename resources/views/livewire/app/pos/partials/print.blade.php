{{--
  Print support for a screen using PrintsReceipts. window.appPosPrint(kind, id), kind 'receipt' | 'shift':
  straight to the USB / Bluetooth ESC/POS printer chosen on the printer setting (localStorage.printer,
  resources/js/printer.js, loaded by the mobile bundle), otherwise the print area below and the browser dialog.
  Only #pos-print-area reaches the paper (pos.css @media print).
--}}
<div id="pos-print-area" wire:key="pos-print-{{ $printSellingId }}-{{ $printCashDrawerId }}">
  @if ($printSellingId && ($printSelling = app(\App\Services\MobileApp\Pos\PosReceipts::class)->printable($printSellingId)))
    <div class="bg-white px-[3mm] py-[2mm] text-black" data-test="pos-receipt-print">
      @include('livewire.app.pos.partials.receipt', ['selling' => $printSelling])
    </div>
  @elseif ($printCashDrawerId && ($printReport = app(\App\Services\MobileApp\Pos\PosReceipts::class)->shiftReport($printCashDrawerId)))
    <div class="bg-white p-[3mm] text-black">
      @include('livewire.app.shift.partials.report', ['report' => $printReport])
    </div>
  @endif
</div>

@script
  <script>
    const paperWidth = () => {
      try {
        const cfg = JSON.parse(localStorage.getItem('printer') || 'null');
        if (cfg && (cfg.paperWidth === '58mm' || cfg.paperWidth === '80mm')) return cfg.paperWidth;
        return localStorage.getItem('pos.paperWidth') === '80mm' ? '80mm' : '58mm';
      } catch (e) {
        return '58mm';
      }
    };
    const toast = (message, type) => window.dispatchEvent(new CustomEvent('app-toast', { detail: { message, type } }));

    $wire.on('app-pos-print', () => {
      requestAnimationFrame(() => {
        const area = document.getElementById('pos-print-area');
        area?.style.setProperty('--pos-paper-width', paperWidth());
        const images = [...(area?.querySelectorAll('img') ?? [])].filter(img => !img.complete);
        Promise.all(images.map(img => new Promise(r => { img.onload = img.onerror = r; })))
          .then(() => setTimeout(() => window.print(), 50));
      });
    });

    const directPrinter = () => {
      try {
        if (typeof Printer !== 'function') return null;
        const cfg = JSON.parse(localStorage.getItem('printer') || 'null');
        if (!cfg || !cfg.printerId || cfg.driver === 'browser') return null;
        const driver = cfg.driver === 'bluetooth' ? 'bluetooth' : 'usb';
        if (!(driver in navigator)) return null;
        return { ...cfg, driver };
      } catch (e) {
        return null;
      }
    };

    const directReady = async (cfg) => {
      if (cfg.driver === 'bluetooth') return !!(await Printer.bluetoothCharacteristic(cfg.printerId));
      return (await navigator.usb.getDevices()).some(d => d.vendorId === cfg.printerId);
    };

    const directPrint = async (cfg, rows) => {
      if (!Array.isArray(rows)) return false;
      const width = paperWidth() === '80mm' ? 48 : 32;
      const ascii = (s) => String(s ?? '').normalize('NFKD').replace(/[\u0300-\u036f]/g, '')
        .replace(/[\u00a0\u2000-\u200b\u202f]/g, ' ').replace(/[^\x20-\x7e\n]/g, '');
      const p = new Printer(cfg.printerId, cfg.driver).font('a');
      p.lineWidth = width;
      const pair = (left, right) => {
        if (left.length + 1 + right.length <= width) {
          p.text(left + ' '.repeat(width - left.length - right.length) + right);
        } else {
          p.text(left).align('right').text(right).align('left');
        }
      };
      rows.forEach(row => {
        switch (row.t) {
          case 'title': p.align('center').size(1, 0).text(ascii(row.text)).size(0, 0).align('left'); break;
          case 'center': p.align('center').text(ascii(row.text)).align('left'); break;
          case 'header': if (cfg.header) p.align('center').text(ascii(cfg.header)).align('left'); break;
          case 'footer': p.align('center').text(ascii(cfg.footer || @js(__('Thank you!')))).align('left'); break;
          case 'rule': p.text('-'.repeat(width)); break;
          case 'pair': pair(ascii(row.left), ascii(row.right)); break;
          default: p.text(ascii(row.text));
        }
      });
      return await p.cut().print();
    };

    window.appPosPrint = async (kind, id) => {
      const cfg = directPrinter();
      if (cfg) {
        try {
          if (await directReady(cfg)) {
            const rows = kind === 'shift' ? await $wire.escposShiftReport(id) : await $wire.escposReceipt(id);
            if (await directPrint(cfg, rows)) {
              toast(@js(__('Sent to the printer')), 'success');
              return;
            }
            toast(@js(__('Printing failed. Printing with the browser instead.')), 'danger');
          } else {
            toast(@js(__('Printer not found. Printing with the browser instead.')), 'info');
          }
        } catch (e) {
          console.error(e);
          toast(e?.name === 'NotFoundError'
            ? @js(__('No printer picked. Printing with the browser instead.'))
            : @js(__('Printing failed. Printing with the browser instead.')), 'info');
        }
      }
      kind === 'shift' ? $wire.printShiftReport(id) : $wire.printReceipt(id);
    };
  </script>
@endscript
