{{--
  POS catalog (app.pos). Product tap → product sheet; "+" adds one. The cart bar opens app.pos.cart.
  Keyboard-wedge scanners type a burst of keys then Enter (outside inputs) → scanBarcode().
  Camera: the search bar opens the layout scanner (continuous); each app-barcode-scanned code → scanBarcode().
  From 840px: the catalog leaves room for the right pane (Pos\Pane: cart → payment → success) and hides the cart bar;
  product columns follow the catalog width (.app-pos-grid). Adding dispatches app-pos-cart-changed for the pane.
--}}
@php
  $products = $this->products;
  $inCart = $this->inCart;
  $totals = $this->cart->totals();
  $count = $this->cart->count();
  $showStock = $this->showStock();
  $canScan = $this->canScan();
  $detailProduct = $this->detailProduct;
@endphp
<div x-data="{
    wedge: '',
    wedgeAt: 0,
    wedgeKey(e) {
        const el = e.target;
        const typing = el && (el.isContentEditable || ['INPUT', 'TEXTAREA', 'SELECT'].includes(el.tagName));
        if (sheet !== null || typing || e.ctrlKey || e.metaKey || e.altKey) { this.wedge = ''; return; }
        const now = performance.now();
        const fast = now - this.wedgeAt <= 60;
        if (e.key === 'Enter') {
            const code = this.wedge.trim();
            this.wedge = '';
            if (fast && code.length >= 3) { e.preventDefault(); $wire.scanBarcode(code); }
            return;
        }
        if (e.key.length !== 1) return;
        this.wedge = (fast ? this.wedge : '') + e.key;
        this.wedgeAt = now;
    },
}" @if ($canScan) @keydown.window="wedgeKey($event)" x-on:app-barcode-scanned.window="$wire.scanBarcode($event.detail.code)" @endif
  class="pos:pr-[var(--pos-pane-width)] print:!pr-0" data-pos-layout data-test="pos-catalog">
  <x-ui.top-bar :title="__('Cashier')">
    <x-slot:actions>
      <x-ui.icon-button icon="heroicon-m-clock" :label="__('Sales history')" :href="route('app.pos.history')" />
      <x-ui.icon-button icon="heroicon-m-ellipsis-vertical" :label="__('Menu')" @click="sheet = 'pos-menu'"
        data-test="pos-menu" />
    </x-slot:actions>
  </x-ui.top-bar>

  <div class="sticky top-[calc(var(--app-topbar-height)+env(safe-area-inset-top))] z-10 space-y-3 border-b border-pos-border bg-pos-page px-4 pb-3 pt-3">
    <x-ui.search-bar wire:model.live.debounce.400ms="search" wire:keydown.enter="submitSearch"
      :placeholder="__('Search (SKU, name, barcode)')" :scan="$canScan ? true : null" continuous data-test="pos-search" />
    <x-ui.chip-group>
      <x-ui.chip :active="$category === ''" wire:click="$set('category', '')" data-test="pos-category-all">{{ __('All') }}</x-ui.chip>
      @foreach ($this->categories as $item)
        <x-ui.chip wire:key="pos-category-{{ $item->id }}" :active="$category === (string) $item->id"
          wire:click="$set('category', '{{ $item->id }}')" data-test="pos-category-{{ $item->id }}">{{ $item->name }}</x-ui.chip>
      @endforeach
    </x-ui.chip-group>
  </div>

  <x-ui.page class="app-pos-catalog">
    <div wire:loading.delay wire:target="search,category"><x-ui.skeleton variant="card" :count="4" /></div>

    <div wire:loading.remove wire:target="search,category">
      @if ($products->isEmpty())
        <x-ui.empty-state icon="heroicon-o-archive-box"
          :title="trim($search) !== '' || $category !== '' ? __('Nothing matches your search') : __('No products yet')">
          @if (trim($search) !== '' || $category !== '')
            <x-ui.button variant="secondary" wire:click="clearFilters">{{ __('Clear search') }}</x-ui.button>
          @endif
        </x-ui.empty-state>
      @else
        <div class="app-pos-grid grid grid-cols-2 gap-3 sm:grid-cols-3">
          @foreach ($products as $product)
            @php
              $tracks = $product->tracksStock();
              $available = (float) ($product->available_stock ?? 0);
              $sellable = !$tracks || $available > 0;
              $qtyInCart = (float) ($inCart[$product->id] ?? 0);
              $image = $product->hero_image;
              $hasImage = $image && $image !== \App\Models\Tenants\Product::PLACEHOLDER_IMAGE;
            @endphp
            <div wire:key="pos-product-{{ $product->id }}" class="flex flex-col border border-pos-border bg-pos-surface"
              data-test="pos-product-{{ $product->id }}">
              <button type="button" wire:click="showProduct({{ $product->id }})"
                @class(['relative aspect-[4/3] w-full overflow-hidden bg-pos-primary-soft pos:aspect-[16/10]', 'opacity-60 grayscale' => !$sellable])>
                <span class="absolute inset-0 flex items-center justify-center text-3xl font-bold text-pos-primary">
                  {{ mb_strtoupper(mb_substr(trim((string) $product->name), 0, 1)) ?: '?' }}
                </span>
                @if ($hasImage)
                  <img src="{{ $image }}" alt="" loading="lazy" class="absolute inset-0 h-full w-full object-cover" onerror="this.remove()" />
                @endif
                <span class="absolute left-1 top-1">
                  @if ($qtyInCart > 0)
                    <x-ui.badge color="primary">{{ __(':count Selected', ['count' => $this->qty($qtyInCart)]) }}</x-ui.badge>
                  @elseif (!$sellable)
                    <x-ui.badge color="danger">{{ __('Out of stock') }}</x-ui.badge>
                  @elseif ($showStock && $tracks)
                    <x-ui.badge>{{ __(':count stock', ['count' => $this->qty($available)]) }}</x-ui.badge>
                  @endif
                </span>
              </button>
              <div class="flex flex-1 items-end gap-2 p-2">
                <button type="button" class="min-w-0 flex-1 text-left" wire:click="showProduct({{ $product->id }})">
                  <span @class(['block truncate text-sm font-semibold', 'text-pos-muted' => !$sellable])>{{ $product->name }}</span>
                  <span class="pos-num block truncate text-sm font-semibold text-pos-primary">{{ price_format((float) $product->selling_price) }}</span>
                </button>
                <x-ui.icon-button icon="heroicon-m-plus" variant="primary" size="sm" :label="__('Add to Cart')"
                  wire:click="add({{ $product->id }})" wire:loading.attr="disabled" wire:target="add({{ $product->id }})"
                  :disabled="!$sellable" data-test="pos-add-{{ $product->id }}" />
              </div>
            </div>
          @endforeach
        </div>
        <x-ui.infinite-scroll :has-more="$this->hasMore" />
      @endif
    </div>

    @if ($count > 0)
      <x-ui.action-bar class="pos:hidden">
        <x-ui.button :href="route('app.pos.cart')" block size="lg" icon="heroicon-m-shopping-cart" data-test="pos-cart-bar">
          <span class="flex-1 text-left">{{ trans_choice(':count item|:count items', (int) ceil($count), ['count' => $this->qty($count)]) }}</span>
          <span class="pos-num">{{ price_format((float) $totals['amount_due']) }}</span>
        </x-ui.button>
      </x-ui.action-bar>
    @endif
  </x-ui.page>

  <x-ui.sheet name="product" :title="__('Order Details')">
    @if ($detailProduct)
      @php
        $units = $detailProduct->priceUnits;
        $tracks = $detailProduct->tracksStock();
        $stock = (float) ($detailProduct->available_stock ?? 0);
        $room = $tracks ? max(0, $stock - (float) ($inCart[$detailProduct->id] ?? 0)) : null;
        $unitOptions = ['' => ($detailProduct->unit ?: __('Base unit')) . ' · ' . price_format((float) $detailProduct->selling_price)]
            + $units->mapWithKeys(fn ($unit) => [$unit->id => $unit->unit . ' · ' . price_format((float) $unit->selling_price)])->all();
      @endphp
      <div class="space-y-4" data-test="pos-product-sheet">
        <div>
          <h3 class="text-lg font-bold">{{ $detailProduct->name }}</h3>
          @if ($detailProduct->category)
            <p class="text-sm text-pos-muted">{{ $detailProduct->category->name }}</p>
          @endif
          <p class="pos-num mt-1 text-lg font-semibold text-pos-primary">{{ price_format((float) $detailProduct->selling_price) }}</p>
          @if ($showStock && $tracks)
            <p @class(['text-sm', 'text-pos-muted' => $stock > 0, 'text-pos-danger' => $stock <= 0])>
              {{ $stock > 0 ? $this->qty($stock) . ' ' . mb_strtolower($detailProduct->unit ?: 'pcs') : __('Out of stock') }}
            </p>
          @endif
          @if ($room !== null && $room <= 0)
            <p class="text-sm text-pos-danger">{{ __('Stock is out') }}</p>
          @endif
        </div>
        <x-ui.stepper keypad wire:model="detail.qty" :min="1" :max="$room !== null && $room >= 1 ? (int) floor($room) : null" :label="__('Quantity')" />
        @if ($units->isNotEmpty())
          <x-ui.select wire:model="detail.price_unit_id" :label="__('Other price')" :options="$unitOptions" />
        @endif
        <x-ui.textarea wire:model="detail.note" :label="__('Note')" rows="2" maxlength="255"
          :placeholder="__('Add note here (optional)')" />
        @if ($this->discountEnabled())
          <x-ui.money-input keypad wire:model="detail.discount" :label="__('Discount')" />
        @endif
      </div>
    @endif
    <x-slot:footer>
      <div class="flex gap-2">
        <x-ui.button variant="ghost" class="flex-1" @click="sheet = null">{{ __('Cancel') }}</x-ui.button>
        <x-ui.button class="flex-1" icon="heroicon-m-shopping-cart" wire:click="addDetail" loading
          data-test="pos-product-add">{{ __('Add to Cart') }}</x-ui.button>
      </div>
    </x-slot:footer>
  </x-ui.sheet>

  <livewire:app.pos.pane />

  @include('livewire.app.pos.partials.menu')
  @include('livewire.app.shift.partials.reminder')
  @include('mobile.offline.pos', ['screen' => 'catalog'])
</div>
