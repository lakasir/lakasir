{{--
  One product: a row on phones, a card in the tablet grid.
  In: $product (with available_stock, category), $qtyInCart, $lineNote, $showStock.
--}}
@php
  $tracks = $product->tracksStock();
  $available = (float) ($product->available_stock ?? 0);
  $sellable = !$tracks || $available > 0;
  $image = $product->hero_image;
  $hasImage = $image && $image !== \App\Models\Tenants\Product::PLACEHOLDER_IMAGE;
  $initial = mb_strtoupper(mb_substr(trim((string) $product->name), 0, 1)) ?: '?';
  $price = price_format((float) $product->selling_price);
  $units = $product->priceUnits
      ->map(fn ($unit) => [
          'id' => $unit->id,
          'unit' => $unit->unit,
          'price' => (float) $unit->selling_price,
          'priceLabel' => price_format((float) $unit->selling_price),
      ])
      ->values()
      ->all();

  if ($qtyInCart > 0) {
      [$badge, $badgeClass] = [__(':count Selected', ['count' => $this->catalogQty($qtyInCart)]), 'bg-pos-primary'];
  } elseif (!$sellable) {
      [$badge, $badgeClass] = [__('Out of stock'), 'bg-pos-danger'];
  } elseif ($showStock && $tracks) {
      [$badge, $badgeClass] = [__(':count stock', ['count' => $this->catalogQty($available)]), 'bg-black/45'];
  } else {
      [$badge, $badgeClass] = [null, null];
  }

  $detail = [
      'id' => $product->id,
      'name' => $product->name,
      'category' => $product->category?->name,
      'price' => $price,
      'baseUnit' => $product->unit,
      'basePrice' => (float) $product->selling_price,
      'units' => $units,
      'image' => $hasImage ? $image : null,
      'initial' => $initial,
      'tracks' => $tracks,
      'showStock' => $showStock,
      'stock' => $available,
      'stockLabel' => $this->catalogQty($available),
      'unit' => mb_strtolower($product->unit ?: 'pcs'),
      'inCart' => $qtyInCart,
      'note' => $lineNote,
  ];
@endphp
<div wire:key="catalog-product-{{ $product->id }}" role="button" tabindex="0"
  @click="$dispatch('pos-catalog-detail', @js($detail)); sheet = 'product-details'"
  @keydown.enter.self="$dispatch('pos-catalog-detail', @js($detail)); sheet = 'product-details'"
  class="flex cursor-pointer gap-4 py-3 outline-none focus-visible:ring-2 focus-visible:ring-pos-primary pos:flex-col pos:gap-2 pos:py-0"
  data-test="catalog-product-{{ $product->id }}">
  <div @class([
      'relative h-20 w-20 shrink-0 overflow-hidden bg-pos-primary-soft pos:aspect-[4/3] pos:h-auto pos:w-full',
      'opacity-60 grayscale' => !$sellable,
  ])>
    <span class="absolute inset-0 flex items-center justify-center text-2xl font-bold text-pos-primary pos:text-4xl">
      {{ $initial }}
    </span>
    @if ($hasImage)
      <img src="{{ $image }}" alt="" loading="lazy" class="absolute inset-0 h-full w-full object-cover"
        onerror="this.remove()" />
    @endif
    @if ($badge)
      <span
        class="{{ $badgeClass }} absolute inset-x-0 bottom-0 truncate px-1 py-0.5 text-center text-[11px] font-semibold text-white pos:text-xs">
        {{ $badge }}
      </span>
    @endif
  </div>

  <div class="flex min-w-0 flex-1 flex-col">
    <p @class(['truncate text-base font-semibold', 'text-pos-muted' => !$sellable])>{{ $product->name }}</p>
    @if ($product->category)
      <p class="truncate text-sm text-pos-muted pos:hidden">{{ $product->category->name }}</p>
    @endif
    <div class="mt-auto flex items-end gap-2 pt-1">
      <div class="min-w-0 flex-1">
        <p class="pos-num truncate text-base font-semibold text-pos-primary">{{ $price }}</p>
      </div>
      @if ($qtyInCart > 0)
        <button type="button" wire:click.stop="catalogAdd({{ $product->id }})" @disabled(!$sellable)
          wire:loading.attr="disabled" wire:target="catalogAdd({{ $product->id }})"
          class="h-10 shrink-0 border border-pos-primary px-3 text-sm font-medium text-pos-primary hover:bg-pos-primary-soft disabled:opacity-50"
          aria-label="{{ __('Add to Cart') }}" data-test="catalog-add-{{ $product->id }}">
          {{ __('Added') }}
        </button>
      @else
        <button type="button" wire:click.stop="catalogAdd({{ $product->id }})" @disabled(!$sellable)
          wire:loading.attr="disabled" wire:target="catalogAdd({{ $product->id }})"
          class="flex h-10 w-10 shrink-0 items-center justify-center rounded-full bg-pos-primary text-white disabled:opacity-50"
          title="{{ __('Add to Cart') }}" aria-label="{{ __('Add to Cart') }}"
          data-test="catalog-add-{{ $product->id }}">
          <x-filament::icon icon="heroicon-m-plus" class="h-5 w-5" />
        </button>
      @endif
    </div>
  </div>
</div>
