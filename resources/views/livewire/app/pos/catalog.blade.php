{{--
  POS catalog (app.pos), local-first: one Alpine cashier (pos.js, appPos) over the browser's snapshot and cart, the same
  online and offline. Product tap → product sheet; "+" adds one. The cart bar opens app.pos.cart on phones.
  Keyboard-wedge scanners type a burst of keys then Enter (outside inputs) → scan(); camera codes arrive as
  app-barcode-scanned. From 840px the right pane holds the cart (partials.cart) and Pay opens the payment / success
  modal (partials.payment, partials.success) over the catalog: ?pay=1, ?pay=1&sale=REF.
  wire:ignore: the cashier is Alpine only; Livewire re-renders only the print area.
--}}
@php
  $canScan = $this->canScan();
  $showStock = $this->showStock();
@endphp
<div class="pos:pr-[var(--pos-pane-width)] print:!pr-0" data-pos-layout data-test="pos-catalog">
  <div wire:ignore x-data="appPos('catalog', @js($this->posOptions()))" data-app-pos
    @app-pos-outbox.window="openSheet('pos-outbox')"
    @if ($canScan)
      @keydown.window="wedgeKey($event, sheet)"
      x-on:app-barcode-scanned.window="scan($event.detail.code)"
    @endif>
    <x-ui.top-bar :title="__('Cashier')">
      <x-slot:actions>
        <x-ui.icon-button icon="heroicon-m-clock" :label="__('Sales history')" :href="route('app.pos.history')"
          x-bind:class="!$store.appOffline?.serverReady && 'pointer-events-none opacity-40'" />
        <x-ui.icon-button icon="heroicon-m-ellipsis-vertical" :label="__('Menu')" @click="sheet = 'pos-menu'" data-test="pos-menu" />
      </x-slot:actions>
    </x-ui.top-bar>

    @include('livewire.app.pos.partials.offline-notice')

    <div class="sticky top-[calc(var(--app-topbar-height)+env(safe-area-inset-top))] z-10 space-y-3 border-b border-pos-border bg-pos-page px-4 pb-3 pt-3">
      <x-ui.search-bar x-model="search" @input="limit = 40" @keydown.enter.prevent="submitSearch()"
        :placeholder="__('Search (SKU, name, barcode)')" :scan="$canScan ? true : null" continuous data-test="pos-search" />
      <x-ui.chip-group>
        <x-ui.chip bind-active="category === ''" @click="setCategory('')" data-test="pos-category-all">{{ __('All') }}</x-ui.chip>
        <template x-for="item in (ready ? s.categories : [])" :key="item.id">
          <x-ui.chip bind-active="category === String(item.id)" @click="setCategory(item.id)" x-bind:data-test="'pos-category-' + item.id"><span x-text="item.name"></span></x-ui.chip>
        </template>
      </x-ui.chip-group>
    </div>

    <x-ui.page class="app-pos-catalog">
      <div x-show="!ready"><x-ui.skeleton variant="card" :count="4" /></div>

      <div x-cloak x-show="ready && s.hasData && matches.length === 0">
        <x-ui.empty-state icon="heroicon-o-archive-box" :title="__('Nothing matches your search')" x-show="search.trim() !== '' || category !== ''">
          <x-ui.button variant="secondary" @click="clearFilters()">{{ __('Clear search') }}</x-ui.button>
        </x-ui.empty-state>
        <x-ui.empty-state icon="heroicon-o-archive-box" :title="__('No products yet')" x-show="search.trim() === '' && category === ''" />
      </div>

      <div x-cloak x-show="ready && matches.length > 0">
        <div class="app-pos-grid grid grid-cols-2 gap-3 sm:grid-cols-3">
          <template x-for="product in shown" :key="product.id">
            <div class="flex flex-col border border-pos-border bg-pos-surface" :data-test="'pos-product-' + product.id">
              <button type="button" @click="openProduct(product)"
                class="relative aspect-[4/3] w-full overflow-hidden bg-pos-primary-soft pos:aspect-[16/10]"
                :class="!sellable(product) && 'opacity-60 grayscale'">
                <span class="absolute inset-0 flex items-center justify-center text-3xl font-bold text-pos-primary"
                  x-text="(String(product.name).trim().charAt(0) || '?').toUpperCase()"></span>
                <template x-if="product.image">
                  <img :src="product.image" alt="" loading="lazy" class="absolute inset-0 h-full w-full object-cover" onerror="this.remove()" />
                </template>
                <span class="absolute left-1 top-1">
                  <x-ui.badge color="primary" x-show="inCart(product.id) > 0"><span x-text="t(':count Selected', { count: qty(inCart(product.id)) })"></span></x-ui.badge>
                  <x-ui.badge color="danger" x-show="inCart(product.id) === 0 && !sellable(product)">{{ __('Out of stock') }}</x-ui.badge>
                  @if ($showStock)
                    <x-ui.badge x-show="inCart(product.id) === 0 && sellable(product) && product.tracks_stock"><span x-text="t(':count stock', { count: qty(stockOf(product)) })"></span></x-ui.badge>
                  @endif
                </span>
              </button>
              <div class="flex flex-1 items-end gap-2 p-2">
                <button type="button" class="min-w-0 flex-1 text-left" @click="openProduct(product)">
                  <span class="block truncate text-sm font-semibold" :class="!sellable(product) && 'text-pos-muted'" x-text="product.name"></span>
                  <span class="pos-num block truncate text-sm font-semibold text-pos-primary" x-text="money(product.selling_price)"></span>
                </button>
                <x-ui.icon-button icon="heroicon-m-plus" variant="primary" size="sm" :label="__('Add to Cart')"
                  @click="add(product)" x-bind:disabled="!sellable(product)" x-bind:data-test="'pos-add-' + product.id" />
              </div>
            </div>
          </template>
        </div>
        <div x-show="hasMore" x-intersect.margin.300px="more()" class="flex justify-center py-6" data-test="pos-more">
          <x-ui.spinner class="h-6 w-6 text-pos-muted" />
        </div>
      </div>

      <div x-cloak x-show="ready && count > 0" class="pos:hidden">
        <x-ui.action-bar>
          <x-ui.button :href="route('app.pos.cart')" block size="lg" icon="heroicon-m-shopping-cart" data-test="pos-cart-bar">
            <span class="flex-1 text-left" x-text="t(Math.ceil(count) === 1 ? ':count item' : ':count items', { count: qty(count) })"></span>
            <span class="pos-num" x-text="money(totals.amount_due)"></span>
          </x-ui.button>
        </x-ui.action-bar>
      </div>
    </x-ui.page>

    <x-ui.sheet name="product" :title="__('Order Details')">
      <template x-if="detail">
        <div class="space-y-4" data-test="pos-product-sheet">
          <div>
            <h3 class="text-lg font-bold" x-text="detail.product.name"></h3>
            <p class="text-sm text-pos-muted" x-show="detail.product.category_id"
              x-text="(s.categories.find(c => Number(c.id) === Number(detail.product.category_id)) || {}).name || ''"></p>
            <p class="pos-num mt-1 text-lg font-semibold text-pos-primary" x-text="money(detail.product.selling_price)"></p>
            @if ($showStock)
              <p x-show="detail.product.tracks_stock" class="text-sm" :class="stockOf(detail.product) > 0 ? 'text-pos-muted' : 'text-pos-danger'"
                x-text="stockOf(detail.product) > 0 ? qty(stockOf(detail.product)) + ' ' + String(detail.product.unit || 'pcs').toLowerCase() : t('Out of stock')"></p>
            @endif
            <p x-show="detailRoom() !== null && detailRoom() <= 0" class="text-sm text-pos-danger">{{ __('Stock is out') }}</p>
          </div>
          <x-ui.stepper keypad model="detail.qty" :min="1" bind-max="detailMax()" :label="__('Quantity')" />
          <template x-if="(detail.product.price_units || []).length > 0">
            <x-ui.select x-model="detail.price_unit_id" :label="__('Other price')">
              <option value="" x-text="unitLabel(detail.product)"></option>
              <template x-for="unit in detail.product.price_units" :key="unit.id">
                <option :value="String(unit.id)" x-text="unitLabel(detail.product, unit)"></option>
              </template>
            </x-ui.select>
          </template>
          <x-ui.textarea x-model="detail.note" :label="__('Note')" rows="2" maxlength="255" :placeholder="__('Add note here (optional)')" />
          @if ($this->discountEnabled())
            <x-ui.money-input keypad model="detail.discount" :label="__('Discount')" />
          @endif
        </div>
      </template>
      <x-slot:footer>
        <div class="flex gap-2">
          <x-ui.button variant="ghost" class="flex-1" @click="sheet = null">{{ __('Cancel') }}</x-ui.button>
          <x-ui.button class="flex-1" icon="heroicon-m-shopping-cart" @click="saveDetail()" data-test="pos-product-add">{{ __('Add to Cart') }}</x-ui.button>
        </div>
      </x-slot:footer>
    </x-ui.sheet>

    <div data-test="pos-pane-root">
      <aside
        class="fixed bottom-0 right-0 top-[calc(var(--app-topbar-height)+env(safe-area-inset-top))] z-[35] hidden w-[var(--pos-pane-width)] flex-col border-l border-pos-border bg-pos-surface pos:flex print:hidden"
        aria-label="{{ __('Cart') }}" data-test="pos-pane" :data-step="step">
        @include('livewire.app.pos.partials.cart', ['pane' => true])
      </aside>

      <div x-cloak x-show="step !== 'cart'" class="fixed inset-0 z-[45] hidden items-center justify-center p-6 pos:flex print:hidden" role="dialog"
        aria-modal="true" :aria-label="step === 'success' ? t('Payment successful!') : t('Payment')"
        @keydown.escape.window="if (sheet === null && step !== 'cart' && !sending) (step === 'success' ? newSale() : closeModal())"
        data-test="pos-pay-modal" :data-step="step">
        <div class="absolute inset-0 bg-black/40" @click="if (sheet === null && !sending) (step === 'success' ? newSale() : closeModal())"></div>
        <div class="relative flex h-[min(90dvh,820px)] w-full max-w-[560px] flex-col bg-pos-surface shadow-xl" data-app-dialog-panel>
          <div x-show="step === 'payment'" class="flex min-h-0 flex-1 flex-col">
            @include('livewire.app.pos.partials.payment', ['pane' => true])
          </div>
          <template x-if="step === 'success'">
            <div class="flex min-h-0 flex-1 flex-col">
              @include('livewire.app.pos.partials.success', ['pane' => true])
            </div>
          </template>
        </div>
      </div>
    </div>

    @include('livewire.app.pos.partials.cart-sheets')
    @include('livewire.app.pos.partials.menu')
    @include('livewire.app.pos.partials.outbox')
  </div>

  @include('livewire.app.shift.partials.reminder')
  @include('livewire.app.pos.partials.print')
</div>
