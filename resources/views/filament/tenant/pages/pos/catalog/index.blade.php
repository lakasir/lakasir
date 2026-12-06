{{--
  Catalog: search, scan, category tabs, products (phone: list rows, tablet: grid), infinite scroll.
  Owner: catalog area (BrowsesCatalog). Sheets (product details, camera) are in catalog/sheets.

  Tile tap → window event `pos-catalog-detail` {product} + sheet 'product-details' (no round trip).
--}}
@php
  $products = $this->catalogProducts;
  $categories = $this->catalogCategories;
  $hasMore = $this->catalogHasMore;
  // From the cart already loaded for the order pane: no query per tile.
  $cartByProduct = $this->cartLines->keyBy('product_id');
  $showStock = feature(\App\Features\ProductStock::class);
  $canScan = feature(\App\Features\ProductBarcode::class);
  $search = trim($catalogSearch);
@endphp
{{-- Keyboard-wedge (HID) scanner: the code comes as a burst of keys <= 60 ms apart, then Enter. --}}
<div x-data="{
    wedge: '',
    wedgeAt: 0,
    wedgeKey(e) {
        const el = e.target;
        const typing = el && (el.isContentEditable || ['INPUT', 'TEXTAREA', 'SELECT'].includes(el.tagName));
        if (this.sheet !== null || typing || e.ctrlKey || e.metaKey || e.altKey) {
            this.wedge = '';
            return;
        }
        const now = performance.now();
        const fast = now - this.wedgeAt <= 60;
        if (e.key === 'Enter') {
            const code = this.wedge.trim();
            this.wedge = '';
            if (fast && code.length >= 3) {
                e.preventDefault();
                this.$wire.scanBarcode(code);
            }
            return;
        }
        if (e.key.length !== 1) return;
        this.wedge = (fast ? this.wedge : '') + e.key;
        this.wedgeAt = now;
    },
}" @keydown.window="wedgeKey($event)" data-test="pos-catalog-root">

  {{-- Search + scan, category tabs (sticky under the header on phones) --}}
  <div class="sticky top-14 z-10 border-b border-pos-border bg-pos-page pos:top-0">
    <div class="flex items-center gap-3 px-4 pt-3 pb-2 pos:px-6">
      <label class="relative flex-1">
        <span class="sr-only">{{ __('Search') }}</span>
        <x-filament::icon icon="heroicon-m-magnifying-glass"
          class="pointer-events-none absolute left-3 top-1/2 h-5 w-5 -translate-y-1/2 text-pos-muted" />
        <input type="search" wire:model.live.debounce.400ms="catalogSearch" autocomplete="off"
          placeholder="{{ __('Search (SKU, name, barcode)') }}" data-test="catalog-search"
          class="h-11 w-full rounded-full border border-pos-border bg-pos-fill pl-10 pr-10 text-sm text-pos-text placeholder:text-pos-muted focus:border-pos-primary focus:ring-0" />
        <span wire:loading.delay wire:target="catalogSearch" class="absolute right-3 top-1/2 -translate-y-1/2">
          <x-filament::loading-indicator class="h-4 w-4 text-pos-muted" />
        </span>
      </label>
      @if ($canScan)
        <span class="h-8 w-px bg-pos-input-border"></span>
        <button type="button" class="flex h-11 w-11 items-center justify-center text-pos-text hover:text-pos-primary"
          @click="sheet = 'barcode-camera'" title="{{ __('Scan barcode') }}" aria-label="{{ __('Scan barcode') }}"
          data-test="catalog-scan">
          <x-filament::icon icon="heroicon-o-qr-code" class="h-6 w-6" />
        </button>
      @endif
    </div>

    <nav class="flex overflow-x-auto px-4 [scrollbar-width:none] pos:px-6" aria-label="{{ __('Category') }}">
      @foreach ([['id' => 'all', 'name' => __('All')], ...$categories->map(fn ($c) => ['id' => $c->id, 'name' => $c->name])->all()] as $tab)
        @php $selected = (string) $catalogCategory === (string) $tab['id']; @endphp
        <button type="button" wire:key="catalog-tab-{{ $tab['id'] }}"
          wire:click="selectCatalogCategory(@js($tab['id']))" data-test="catalog-tab-{{ $tab['id'] }}"
          @class([
              'mb-2 mr-2 h-9 shrink-0 whitespace-nowrap px-4 text-sm transition-colors',
              'bg-pos-primary font-semibold text-white' => $selected,
              'bg-pos-fill text-pos-muted hover:text-pos-text' => !$selected,
          ])>
          {{ $tab['name'] }}
        </button>
      @endforeach
    </nav>
  </div>

  {{-- Loading bar while the list changes --}}
  <div wire:loading.delay wire:target="catalogSearch,selectCatalogCategory,clearCatalogSearch"
    class="h-0.5 w-full animate-pulse bg-pos-primary"></div>

  <div wire:loading.class="opacity-50" wire:target="catalogSearch,selectCatalogCategory,clearCatalogSearch"
    class="transition-opacity">
    @if ($products->isEmpty())
      <div class="flex flex-col items-center justify-center gap-3 px-6 py-20 text-center" data-test="catalog-empty">
        <x-filament::icon icon="heroicon-o-archive-box" class="h-12 w-12 text-pos-muted" />
        <p class="text-base font-semibold">
          {{ $search === '' ? __('No products yet') : __('No products match ":query"', ['query' => $search]) }}
        </p>
        @if ($search !== '')
          <button type="button" wire:click="clearCatalogSearch"
            class="h-11 border border-pos-input-border px-4 text-sm font-semibold hover:bg-pos-fill">
            {{ __('Clear search') }}
          </button>
        @endif
      </div>
    @else
      <div
        class="divide-y divide-pos-border px-4 pos:grid pos:grid-cols-[repeat(auto-fill,minmax(180px,1fr))] pos:gap-x-5 pos:gap-y-6 pos:divide-y-0 pos:px-6 pos:py-5"
        data-test="catalog-products">
        @foreach ($products as $product)
          @include('filament.tenant.pages.pos.catalog.tile', [
              'product' => $product,
              'qtyInCart' => (float) ($cartByProduct->get($product->id)?->qty ?? 0),
              'lineNote' => $cartByProduct->get($product->id)?->note,
              'showStock' => $showStock,
          ])
        @endforeach
      </div>

      @if ($hasMore)
        <div wire:key="catalog-more-{{ $catalogLimit }}" x-intersect.margin.400px="$wire.loadMoreCatalog()"
          class="flex items-center justify-center gap-2 py-6 text-sm text-pos-muted" data-test="catalog-more">
          <x-filament::loading-indicator class="h-5 w-5" />
          <span>{{ __('Loading...') }}</span>
        </div>
      @else
        <div class="h-8"></div>
      @endif
    @endif
  </div>
</div>
