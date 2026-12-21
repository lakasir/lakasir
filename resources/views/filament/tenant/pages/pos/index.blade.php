{{--
  POS v2 layout shell. Each area renders its own partials (see App\Filament\Tenant\Pages\POS\Concerns):

    catalog/index, catalog/sheets            BrowsesCatalog
    cart/pane, cart/screen, cart/total-bar,  EditsOrder
    cart/sheets
    payment/flow                              TakesPayment
    shift/gate, shift/close, shift/report,   ManagesShift
    shift/reminder
    shift/movement
    history/index, receipt/print             BrowsesHistory

  UI state lives in the root x-data and is visible to every partial:
    screen: 'catalog' | 'cart' | 'history' | 'close-shift'   (cart: phone only; tablet shows the pane)
    sheet:  null | '<sheet name>'                              (see components/pos/sheet)
    wide:   true at 840px and up
  Window events: pos-screen {screen}, pos-open-sheet {name}, pos-close-sheet, pos-toast {message, type}, pos-print.
--}}
@php
  $needsShift = $this->needsShift();
@endphp
<div class="pos min-h-dvh font-sans" x-data="{
    screen: 'catalog',
    sheet: null,
    wide: window.matchMedia('(min-width: 840px)').matches,
    toasts: [],
    toast(message, type = 'success') {
        const id = Date.now() + Math.random();
        this.toasts.push({ id, message, type });
        setTimeout(() => this.toasts = this.toasts.filter(t => t.id !== id), type === 'danger' ? 6000 : 3500);
    },
    init() {
        window.matchMedia('(min-width: 840px)').addEventListener('change', e => {
            this.wide = e.matches;
            if (this.wide && this.screen === 'cart') this.screen = 'catalog';
        });

        {{-- Phone keyboards overlay the page without resizing it: expose the keyboard height (--pos-kb)
             and the visible height (--pos-vh) so sheets sit above the keyboard (x-pos.sheet). --}}
        const vv = window.visualViewport;
        if (vv) {
            const sync = () => {
                const kb = Math.max(0, Math.round(window.innerHeight - vv.height - vv.offsetTop));
                this.$el.style.setProperty('--pos-kb', kb + 'px');
                this.$el.style.setProperty('--pos-vh', Math.round(vv.height) + 'px');
            };
            vv.addEventListener('resize', sync);
            vv.addEventListener('scroll', sync);
            sync();
        }
        {{-- Keep the focused field in view once the keyboard has opened. --}}
        this.$el.addEventListener('focusin', e => {
            if (this.wide || !e.target.matches('input, textarea, select')) return;
            setTimeout(() => e.target.scrollIntoView({ block: 'nearest' }), 300);
        });
    },
}" @pos-screen.window="screen = $event.detail.screen" @pos-open-sheet.window="sheet = $event.detail.name"
  @pos-close-sheet.window="sheet = null" @pos-toast.window="toast($event.detail.message, $event.detail.type)">

  {{-- Header --}}
  <header class="sticky top-0 z-20 flex h-14 items-center gap-2 border-b border-pos-border bg-pos-surface px-4">
    <a href="{{ url('/member') }}" class="-ml-1 p-1 text-pos-muted hover:text-pos-text" title="{{ __('Back to admin') }}"
      aria-label="{{ __('Back to admin') }}">
      <x-filament::icon icon="heroicon-m-arrow-left" class="h-5 w-5" />
    </a>
    <div class="min-w-0 flex-1">
      <h1 class="truncate text-base font-semibold leading-tight">{{ __('Cashier') }}</h1>
      <p class="truncate text-xs text-pos-muted">{{ $this->shopName() }}</p>
    </div>

    {{-- Full screen (hidden where the browser has no Fullscreen API, e.g. Safari on iPhone) --}}
    <div x-data="{
        supported: !!(document.fullscreenEnabled || document.webkitFullscreenEnabled),
        active: false,
        sync() { this.active = !!(document.fullscreenElement || document.webkitFullscreenElement); },
        toggle() {
          const el = document.documentElement;
          const request = (el.requestFullscreen || el.webkitRequestFullscreen)?.bind(el);
          const exit = (document.exitFullscreen || document.webkitExitFullscreen)?.bind(document);
          const result = this.active ? exit?.() : request?.();
          result?.catch?.(() => {});
        },
      }" x-init="sync()" @fullscreenchange.document="sync()" @webkitfullscreenchange.document="sync()">
      <button type="button" x-cloak x-show="supported" class="p-2 text-pos-muted hover:text-pos-text" @click="toggle()"
        :title="active ? @js(__('Exit full screen')) : @js(__('Full screen'))"
        :aria-label="active ? @js(__('Exit full screen')) : @js(__('Full screen'))" data-test="pos-fullscreen">
        <x-filament::icon icon="heroicon-m-arrows-pointing-out" class="h-5 w-5" x-show="!active" />
        <x-filament::icon icon="heroicon-m-arrows-pointing-in" class="h-5 w-5" x-cloak x-show="active" />
      </button>
    </div>

    <div class="relative" x-data="{ open: false }" @click.outside="open = false" @keydown.escape="open = false">
      <button type="button" class="p-2 text-pos-muted hover:text-pos-text" @click="open = !open"
        aria-label="{{ __('Menu') }}" data-test="pos-menu">
        <x-filament::icon icon="heroicon-m-ellipsis-vertical" class="h-5 w-5" />
      </button>
      <div x-cloak x-show="open" x-transition
        class="absolute right-0 z-30 mt-1 w-64 border border-pos-border bg-pos-surface py-1 text-sm shadow-lg">
        <p class="truncate px-4 py-2 text-xs text-pos-muted">
          {{ __('Signed in as :name', ['name' => auth()->user()?->name ?: auth()->user()?->email]) }}
        </p>
        @if ($label = $this->shiftOpenedLabel())
          <p class="truncate px-4 pb-2 text-xs text-pos-muted" data-test="pos-shift-opened">{{ $label }}</p>
        @endif
        <button type="button" class="block w-full px-4 py-2 text-left hover:bg-pos-fill"
          @click="open = false; screen = 'history'; $wire.openHistory()">
          {{ __('Sales history') }}
        </button>
        @if ($this->canMoveCash())
          <button type="button" class="block w-full px-4 py-2 text-left hover:bg-pos-fill"
            @click="open = false; sheet = 'cash-movement'" data-test="pos-cash-movement">
            {{ __('Cash in / out') }}
          </button>
        @endif
        @if ($this->canCloseShift())
          <button type="button" class="block w-full px-4 py-2 text-left hover:bg-pos-fill"
            @click="open = false; screen = 'close-shift'; $wire.startCloseShift()">
            {{ __('Close shift') }}
          </button>
        @endif
        <a href="{{ url('/member/printer') }}" class="block px-4 py-2 hover:bg-pos-fill">{{ __('Printer setting') }}</a>
        <a href="{{ url('/member') }}" class="block px-4 py-2 hover:bg-pos-fill">{{ __('Back to admin') }}</a>
        <form method="POST" action="{{ filament()->getLogoutUrl() }}">
          @csrf
          <button type="submit" class="block w-full px-4 py-2 text-left text-pos-danger hover:bg-pos-fill">
            {{ __('Sign out') }}
          </button>
        </form>
      </div>
    </div>
  </header>

  {{-- Offline banner (Livewire) --}}
  <div wire:offline class="fixed inset-x-0 bottom-0 z-50 bg-pos-danger px-4 py-2 text-center text-sm text-white">
    {{ __('You are offline. Changes will not be saved until the connection is back.') }}
  </div>

  @if ($needsShift)
    @include('filament.tenant.pages.pos.shift.gate')
  @else
    <div class="pos:flex pos:h-[calc(100dvh-3.5rem)]">
      <main class="min-w-0 flex-1 pb-24 pos:overflow-y-auto pos:pb-0" data-test="pos-catalog">
        @include('filament.tenant.pages.pos.catalog.index')
      </main>

      <aside
        class="hidden w-[var(--pos-pane-width)] shrink-0 flex-col border-l border-pos-border bg-pos-surface pos:flex"
        data-test="pos-order-pane">
        @include('filament.tenant.pages.pos.cart.pane')
      </aside>
    </div>

    {{-- Phone: sticky total bar → full-screen cart --}}
    <div class="pos:hidden">
      @include('filament.tenant.pages.pos.cart.total-bar')
    </div>
    <div x-cloak x-show="screen === 'cart' && !wide" class="fixed inset-0 z-30 flex flex-col bg-pos-page"
      data-test="pos-cart-screen">
      @include('filament.tenant.pages.pos.cart.screen')
    </div>

    @include('filament.tenant.pages.pos.catalog.sheets')
    @if ($this->canMoveCash())
      @include('filament.tenant.pages.pos.shift.movement')
    @endif
    @include('filament.tenant.pages.pos.cart.sheets')
    @include('filament.tenant.pages.pos.payment.flow')
    @if ($this->shiftReminderEnabled())
      @include('filament.tenant.pages.pos.shift.reminder')
    @endif
  @endif

  {{-- Full-screen areas (phone and tablet) --}}
  <div x-cloak x-show="screen === 'history'" class="fixed inset-0 z-30 flex flex-col bg-pos-page"
    data-test="pos-history-screen">
    @include('filament.tenant.pages.pos.history.index')
  </div>
  <div x-cloak x-show="screen === 'close-shift'" class="fixed inset-0 z-30 flex flex-col bg-pos-page"
    data-test="pos-close-shift-screen">
    @include('filament.tenant.pages.pos.shift.close')
  </div>

  {{-- Toasts --}}
  <div class="pointer-events-none fixed inset-x-0 top-16 z-50 flex flex-col items-center gap-2 px-4" aria-live="polite">
    <template x-for="t in toasts" :key="t.id">
      <div class="pointer-events-auto w-full max-w-sm px-4 py-3 text-sm text-white shadow-lg"
        :class="{
            'bg-pos-success': t.type === 'success',
            'bg-pos-danger': t.type === 'danger',
            'bg-gray-800': t.type !== 'success' && t.type !== 'danger'
        }"
        x-text="t.message"></div>
    </template>
  </div>

  {{-- Print area: only this reaches the paper (pos.css @media print) --}}
  <div id="pos-print-area" wire:key="pos-print-{{ $printSellingId }}-{{ $printCashDrawerId }}">
    @if ($printSellingId)
      @include('filament.tenant.pages.pos.receipt.print', ['sellingId' => $printSellingId])
    @elseif ($printCashDrawerId)
      @include('filament.tenant.pages.pos.shift.report', ['cashDrawerId' => $printCashDrawerId])
    @endif
  </div>
</div>

@script
  <script>
    window.lakasirCurrency = @js($currency);
    window.lakasirLocale = @js($locale);
    // Display-only money format (the server owns every total): posMoney(12500) → "Rp 12.500,00".
    window.posMoney = (n) => new Intl.NumberFormat(@js(str_replace('_', '-', $locale)), {
      style: 'currency', currency: @js($currency),
    }).format(Number(n) || 0);

    // Print once the print area has the new receipt/report and its images loaded.
    $wire.on('pos-print', () => {
      requestAnimationFrame(() => {
        applyPaperWidth();
        const area = document.getElementById('pos-print-area');
        const images = [...area.querySelectorAll('img')].filter(img => !img.complete);
        Promise.all(images.map(img => new Promise(r => { img.onload = img.onerror = r; })))
          .then(() => setTimeout(() => window.print(), 50));
      });
    });

    // Paper width from the printer setting ('58mm' | '80mm'); the old per-device toggle is the fallback.
    window.posPaperWidth = () => {
      try {
        const cfg = JSON.parse(localStorage.getItem('printer') || 'null');
        if (cfg && (cfg.paperWidth === '58mm' || cfg.paperWidth === '80mm')) return cfg.paperWidth;
        return localStorage.getItem('pos.paperWidth') === '80mm' ? '80mm' : '58mm';
      } catch (e) {
        return '58mm';
      }
    };
    const applyPaperWidth = () => document.getElementById('pos-print-area')
      ?.style.setProperty('--pos-paper-width', window.posPaperWidth());
    applyPaperWidth();

    // Direct printer chosen on /member/printer (localStorage.printer): USB (WebUSB) or Bluetooth BLE (Web Bluetooth),
    // Chrome/Edge only. Null when none is set or this browser cannot reach it.
    window.posDirectPrinter = () => {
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

    // Is the printer reachable right now? USB: plugged in and allowed. Bluetooth: connect now (after a reload this may
    // open the device picker once, so call it straight from the click, before any server round trip).
    window.posDirectReady = async (cfg) => {
      if (cfg.driver === 'bluetooth') return !!(await Printer.bluetoothCharacteristic(cfg.printerId));
      return (await navigator.usb.getDevices()).some(d => d.vendorId === cfg.printerId);
    };

    // Send rows from PrintsEscPos (escposReceipt / escposShiftReport) to the printer as ESC/POS text.
    window.posDirectPrint = async (cfg, rows) => {
      if (!Array.isArray(rows)) return false;
      const width = window.posPaperWidth() === '80mm' ? 48 : 32; // characters per line
      // Thermal printers speak plain ASCII: drop accents and non-breaking spaces from formatted money.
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

    // Print a sale's receipt or a shift report: straight to the USB/Bluetooth printer when one is set and reachable
    // (like v1), otherwise with the browser's print dialog.
    window.posPrint = async (kind, id) => {
      const toast = (message, type) => window.dispatchEvent(new CustomEvent('pos-toast', { detail: { message, type } }));
      const cfg = window.posDirectPrinter();
      if (cfg) {
        try {
          if (await window.posDirectReady(cfg)) {
            const rows = kind === 'shift' ? await $wire.escposShiftReport(id) : await $wire.escposReceipt(id);
            if (await window.posDirectPrint(cfg, rows)) {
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

    // A failed request (server error, lost connection) gets a toast instead of Livewire's error modal.
    Livewire.hook('request', ({ fail }) => {
      fail(({ status, preventDefault }) => {
        if (status === 419) return; // session expired: let Livewire offer the reload
        preventDefault();
        window.dispatchEvent(new CustomEvent('pos-toast', {
          detail: {
            type: 'danger',
            message: status === 0 || !navigator.onLine
              ? @js(__('No connection. Check the network and try again.'))
              : @js(__('Something went wrong. Please try again.')),
          },
        }));
      });
    });
  </script>
@endscript
