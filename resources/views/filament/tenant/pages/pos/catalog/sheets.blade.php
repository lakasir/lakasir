{{--
  Catalog sheets. Owner: catalog area (BrowsesCatalog).

  product-details  filled from the tile's `pos-catalog-detail` event (no round trip), adds via $wire.catalogAdd().
  barcode-camera   html5-qrcode camera scanner (loaded lazily, same source as the panel asset); stays open for
                   continuous scans, each code → $wire.scanBarcode(code).
--}}
@php
  $catalogDiscount = feature(\App\Features\Discount::class);
@endphp

{{-- Product details ("Order Details") --}}
<div x-data="{
    p: null,
    qty: 1,
    note: '',
    discount: '',
    unitId: '',
    busy: false,
    open(detail) {
        this.p = detail;
        this.qty = 1;
        this.note = detail.note || '';
        this.discount = '';
        this.unitId = '';
        this.busy = false;
    },
    get unit() {
        return this.p && this.p.units.find(u => String(u.id) === String(this.unitId)) || null;
    },
    get unitPrice() {
        return this.unit ? posMoney(this.unit.price) : this.p?.price;
    },
    get room() {
        return this.p && this.p.tracks ? Math.max(0, this.p.stock - this.p.inCart) : null;
    },
    get canAdd() {
        const qty = Number(this.qty);
        return !!this.p && qty > 0 && (this.room === null || qty <= this.room);
    },
    setQty(value) {
        let qty = Math.max(1, Math.floor(Number(value) || 1));
        if (this.room !== null && this.room >= 1) qty = Math.min(qty, Math.floor(this.room));
        this.qty = qty;
    },
    async add() {
        if (!this.canAdd || this.busy) return;
        this.busy = true;
        try {
            const ok = await this.$wire.catalogAdd(this.p.id, Number(this.qty), this.note,
                this.discount === '' ? null : String(this.discount),
                this.unitId === '' ? null : Number(this.unitId));
            if (ok) this.sheet = null;
        } finally {
            this.busy = false;
        }
    },
}" @pos-catalog-detail.window="open($event.detail)">
  <x-pos.sheet name="product-details" :title="__('Order Details')">
    <template x-if="p">
      <div class="flex flex-col gap-4" data-test="catalog-details">
        <div class="relative aspect-[16/11] max-h-60 w-full overflow-hidden bg-pos-primary-soft">
          <span class="absolute inset-0 flex items-center justify-center text-5xl font-bold text-pos-primary"
            x-text="p.initial"></span>
          <template x-if="p.image">
            <img :src="p.image" alt="" class="absolute inset-0 h-full w-full object-cover"
              x-on:error="$el.remove()" />
          </template>
        </div>

        <div>
          <h3 class="text-xl font-bold" x-text="p.name"></h3>
          <p class="text-sm text-pos-muted" x-show="p.category" x-text="p.category"></p>
        </div>

        <div class="flex flex-wrap items-center gap-3">
          <template x-if="p.showStock && p.tracks">
            <span class="flex items-center gap-3 text-sm">
              <span :class="p.stock > 0 ? 'text-pos-muted' : 'text-pos-danger'"
                x-text="p.stock > 0 ? p.stockLabel + ' ' + p.unit : @js(__('Out of stock'))"></span>
              <span class="h-5 w-px bg-pos-input-border"></span>
            </span>
          </template>
          <span class="pos-num text-lg font-semibold text-pos-primary" x-text="unitPrice"></span>

          <div class="ml-auto flex items-center border border-pos-input-border" data-test="catalog-details-qty">
            <button type="button" class="flex h-10 w-10 items-center justify-center disabled:opacity-40"
              :disabled="qty <= 1" @click="setQty(qty - 1)" aria-label="{{ __('Decrease') }}">
              <x-filament::icon icon="heroicon-m-minus" class="h-5 w-5" />
            </button>
            <input type="text" inputmode="numeric" class="pos-num h-10 w-12 border-0 bg-transparent p-0 text-center focus:ring-0"
              :value="qty" @change="setQty($event.target.value); $event.target.value = qty"
              aria-label="{{ __('Quantity') }}" />
            <button type="button" class="flex h-10 w-10 items-center justify-center disabled:opacity-40"
              :disabled="room !== null && qty + 1 > room" @click="setQty(qty + 1)" aria-label="{{ __('Increase') }}">
              <x-filament::icon icon="heroicon-m-plus" class="h-5 w-5" />
            </button>
          </div>
        </div>

        <p class="text-sm text-pos-danger" x-show="room !== null && room <= 0">
          {{ __('Stock is out') }}
        </p>

        <template x-if="p.units.length">
          <div data-test="catalog-details-units">
            <span class="mb-2 block text-sm font-medium">{{ __('Other price') }}</span>
            <div class="grid grid-cols-2 gap-2">
              <button type="button" class="h-11 border px-3 text-left text-sm font-semibold"
                :class="unitId === '' ? 'border-pos-primary bg-pos-primary-soft text-pos-primary' : 'border-pos-border bg-pos-fill'"
                @click="unitId = ''" data-test="catalog-details-unit-base">
                <span class="block truncate" x-text="p.baseUnit || @js(__('Base unit'))"></span>
                <span class="pos-num block text-xs font-normal" x-text="p.price"></span>
              </button>
              <template x-for="u in p.units" :key="u.id">
                <button type="button" class="h-11 border px-3 text-left text-sm font-semibold"
                  :class="String(unitId) === String(u.id) ? 'border-pos-primary bg-pos-primary-soft text-pos-primary' : 'border-pos-border bg-pos-fill'"
                  @click="unitId = u.id" :data-test="'catalog-details-unit-' + u.id">
                  <span class="block truncate" x-text="u.unit"></span>
                  <span class="pos-num block text-xs font-normal" x-text="u.priceLabel"></span>
                </button>
              </template>
            </div>
          </div>
        </template>

        <label class="block">
          <span class="sr-only">{{ __('Note') }}</span>
          <textarea x-model="note" maxlength="255" rows="2" placeholder="{{ __('Add note here (optional)') }}"
            class="w-full border-pos-input-border bg-pos-fill text-sm text-pos-text placeholder:text-pos-muted focus:border-pos-primary focus:ring-0"
            data-test="catalog-details-note"></textarea>
          <span class="block text-right text-xs text-pos-muted" x-text="note.length + '/255'"></span>
        </label>

        @if ($catalogDiscount)
          <label class="block">
            <span class="mb-1 block text-sm font-medium">{{ __('Discount') }}</span>
            <input type="text" inputmode="decimal" x-model="discount" placeholder="0"
              @input="discount = $event.target.value.replace(/[^0-9.]/g, '')"
              class="pos-num h-11 w-full border-pos-input-border bg-pos-fill text-sm focus:border-pos-primary focus:ring-0"
              data-test="catalog-details-discount" />
          </label>
        @endif
      </div>
    </template>

    <x-slot:footer>
      <div class="flex gap-3">
        {{-- Phone: icon-only buttons (labels stay for screen readers); tablet/desktop: icon + label --}}
        <button type="button"
          class="flex h-11 w-11 shrink-0 items-center justify-center border border-pos-input-border font-semibold hover:bg-pos-fill pos:w-auto pos:flex-1 pos:px-4"
          @click="sheet = null" title="{{ __('Cancel') }}" aria-label="{{ __('Cancel') }}"
          data-test="catalog-details-cancel">
          <x-filament::icon icon="heroicon-m-x-mark" class="h-5 w-5 pos:hidden" />
          <span class="hidden pos:inline">{{ __('Cancel') }}</span>
        </button>
        <button type="button"
          class="flex h-11 flex-1 items-center justify-center gap-2 bg-pos-primary px-4 font-semibold text-white disabled:opacity-50"
          :disabled="!canAdd || busy" @click="add()" title="{{ __('Add to Cart') }}"
          aria-label="{{ __('Add to Cart') }}" data-test="catalog-details-add">
          <x-filament::loading-indicator class="h-5 w-5" x-show="busy" />
          <x-filament::icon icon="heroicon-m-shopping-cart" class="h-5 w-5 pos:hidden" x-show="!busy" />
          <x-filament::icon icon="heroicon-m-plus" class="hidden h-5 w-5 pos:block" x-show="!busy" />
          <span class="hidden pos:inline">{{ __('Add to Cart') }}</span>
        </button>
      </div>
    </x-slot:footer>
  </x-pos.sheet>
</div>

{{-- Camera barcode scanner --}}
@if (feature(\App\Features\ProductBarcode::class))
  <div x-data="{
      scanner: null,
      error: null,
      starting: false,
      lastCode: null,
      lastAt: 0,
      init() {
          this.$watch('sheet', value => value === 'barcode-camera' ? this.start() : this.stop());
      },
      load() {
          if (window.Html5Qrcode) return Promise.resolve();
          return new Promise((resolve, reject) => {
              const script = document.createElement('script');
              script.src = 'https://unpkg.com/html5-qrcode';
              script.onload = resolve;
              script.onerror = reject;
              document.head.appendChild(script);
          });
      },
      async start() {
          this.error = null;
          this.starting = true;
          try {
              try {
                  await this.load();
              } catch (e) {
                  this.error = @js(__('Can\'t load the scanner. Check the connection and try again.'));
                  return;
              }
              await new Promise(resolve => setTimeout(resolve, 200));
              if (this.sheet !== 'barcode-camera') return;
              this.scanner ??= new Html5Qrcode('pos-camera-reader');
              await this.scanner.start({ facingMode: 'environment' }, { fps: 10, qrbox: { width: 260, height: 160 } },
                  code => this.found(code), () => {});
              if (this.sheet !== 'barcode-camera') this.stop();
          } catch (e) {
              const text = String((e && e.name) || e);
              this.error = /NotAllowed|Permission/i.test(text)
                  ? @js(__('Can\'t use the camera. Allow camera access in the browser settings.'))
                  : @js(__('No camera found on this device.'));
          } finally {
              this.starting = false;
          }
      },
      async stop() {
          if (this.scanner && this.scanner.isScanning) {
              try { await this.scanner.stop(); } catch (e) {}
          }
      },
      found(code) {
          const now = Date.now();
          if (code === this.lastCode && now - this.lastAt < 2000) return;
          this.lastCode = code;
          this.lastAt = now;
          if (navigator.vibrate) navigator.vibrate(100);
          this.$wire.scanBarcode(code);
      },
  }">
    <x-pos.sheet name="barcode-camera" :title="__('Scan barcode')">
      <div class="flex flex-col items-center gap-3" data-test="catalog-camera">
        <div wire:ignore id="pos-camera-reader" class="w-full overflow-hidden bg-black" x-show="!error"></div>
        <div x-show="starting && !error" class="flex items-center gap-2 text-sm text-pos-muted">
          <x-filament::loading-indicator class="h-5 w-5" />
          <span>{{ __('Loading...') }}</span>
        </div>
        <template x-if="error">
          <div class="flex flex-col items-center gap-3 py-8 text-center">
            <x-filament::icon icon="heroicon-o-video-camera-slash" class="h-12 w-12 text-pos-muted" />
            <p class="text-sm" x-text="error"></p>
            <button type="button" class="h-11 border border-pos-input-border px-4 text-sm font-semibold hover:bg-pos-fill"
              @click="start()">
              {{ __('Try again') }}
            </button>
          </div>
        </template>
        <p x-show="!error" class="text-center text-sm text-pos-muted">{{ __('Point the camera at a barcode') }}</p>
      </div>
    </x-pos.sheet>
  </div>
@endif
