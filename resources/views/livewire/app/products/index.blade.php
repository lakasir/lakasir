<div x-on:app-barcode-scanned.window="$wire.handleScan($event.detail.code)">
  <x-ui.top-bar :title="__('Products')">
    <x-slot:actions>
      @if ($this->allows('import product'))
        <x-ui.icon-button icon="heroicon-m-arrow-up-tray" :label="__('Import product')" :href="route('app.products.import')"
          data-test="products-import" />
      @endif
      @if ($this->allows('delete product') && $this->canSelectRows())
        <x-ui.selection-toggle :active="$selecting" data-test="products-select" />
      @endif
    </x-slot:actions>
  </x-ui.top-bar>

  <x-ui.page>
    <x-ui.search-bar wire:model.live.debounce.400ms="search" :placeholder="__('Search (SKU, name, barcode)')" :scan="true"
      wire:keydown.enter="handleScan($event.target.value)">
      <x-slot:actions>
        <x-ui.icon-button icon="heroicon-m-funnel" :label="__('Filter')" @click="sheet = 'product-filters'"
          data-test="products-filter" />
      </x-slot:actions>
    </x-ui.search-bar>

    <x-ui.chip-group>
      <x-ui.chip :active="($filters['show'] ?? '') === ''" wire:click="$set('filters.show', '')">{{ __('All') }}</x-ui.chip>
      <x-ui.chip :active="($filters['show'] ?? '') === '1'" wire:click="$set('filters.show', '1')"
        data-test="filter-active">{{ __('Active') }}</x-ui.chip>
      <x-ui.chip :active="($filters['show'] ?? '') === '0'" wire:click="$set('filters.show', '0')"
        data-test="filter-inactive">{{ __('Inactive') }}</x-ui.chip>
      @php $nearlyExpired = in_array($filters['expired'] ?? null, [true, '1', 1], true); @endphp
      <x-ui.chip :active="$nearlyExpired" icon="heroicon-m-clock"
        wire:click="$set('filters.expired', {{ $nearlyExpired ? 'null' : '\'1\'' }})"
        data-test="filter-expired">{{ __('Nearly expired') }}</x-ui.chip>
    </x-ui.chip-group>

    <x-ui.filter-chips :chips="$this->filterChips()" />
  </x-ui.page>

  <div wire:loading.delay wire:target="search,filters,applyFilterDraft"><x-ui.skeleton variant="list" :count="5" /></div>

  <div wire:loading.remove wire:target="search,filters,applyFilterDraft">
    @if ($this->rows->isEmpty())
      <x-ui.empty-state icon="heroicon-o-archive-box"
        :title="$this->hasActiveFilters() ? __('Nothing matches your search') : __('No products yet')">
        @if ($this->hasActiveFilters())
          <x-ui.button variant="secondary" wire:click="resetList">{{ __('Clear search') }}</x-ui.button>
        @elseif ($this->allows('create product'))
          <x-ui.button :href="route('app.products.create')">{{ __('New product') }}</x-ui.button>
        @endif
      </x-ui.empty-state>
    @else
      <x-ui.list>
        @foreach ($this->rows as $product)
          @php
            $subtitle = collect([$product->category?->name, $product->sku])->filter()->implode(' · ');
          @endphp
          <x-ui.list-item wire:key="product-{{ $product->id }}" :title="$product->name" :subtitle="$subtitle"
            :meta="price_format((float) $product->selling_price)" :image="$product->hero_image"
            :href="route('app.products.show', ['record' => $product->id])" :selectable="$selecting"
            :selected="$this->isSelected($product->id)" :value="$product->id" data-test="product-row-{{ $product->id }}">
            <x-slot:trailing>
              <span class="flex items-center gap-1">
                @if ($this->tracksStock() && !$product->is_non_stock)
                  <span class="pos-num text-pos-muted">{{ __('Stock') }}: {{ (float) $product->stocks_sum_stock }} {{ $product->unit }}</span>
                @elseif ($this->tracksStock())
                  <x-ui.badge color="warning">{{ __('Non stock') }}</x-ui.badge>
                @endif
                @if ($product->trashed())
                  <x-ui.badge color="danger">{{ __('Deleted') }}</x-ui.badge>
                @elseif (!$product->show)
                  <x-ui.badge color="gray">{{ __('Inactive') }}</x-ui.badge>
                @endif
              </span>
            </x-slot:trailing>
          </x-ui.list-item>
        @endforeach
      </x-ui.list>
      <x-ui.infinite-scroll :has-more="$this->hasMore" />
    @endif
  </div>

  @if ($selecting)
    <x-ui.selection-bar :count="count($selected)" />
  @elseif ($this->allows('create product'))
    <x-ui.fab :label="__('New product')" :href="route('app.products.create')" />
  @endif

  <x-ui.filter-sheet name="product-filters">
    <x-ui.select wire:model="filterDraft.show" :label="__('Status')"
      :options="[
          '' => __('All'),
          '1' => __('Active'),
          '0' => __('Inactive'),
      ]" />
    <x-ui.select wire:model="filterDraft.trashed" :label="__('Trashed records')"
      :options="[
          '' => __('Without trashed'),
          'with' => __('With trashed'),
          'only' => __('Only trashed'),
      ]" />
    <x-ui.select wire:model="filterDraft.expired" :label="__('Expired')" :options="$this->yesNoOptions()"
      :placeholder="__('All')" :hint="__('Products with a stock batch expiring within 20 days')" data-test="filter-expired-select" />
    @if ($this->tracksStock())
      <x-ui.select wire:model="filterDraft.category_id" :label="__('Category')" :options="$this->categories"
        :placeholder="__('All')" data-test="filter-category" />
      <x-ui.select wire:model="filterDraft.is_non_stock" :label="__('Non stock')" :options="$this->yesNoOptions()"
        :placeholder="__('All')" data-test="filter-non-stock" />
    @endif
  </x-ui.filter-sheet>
</div>
