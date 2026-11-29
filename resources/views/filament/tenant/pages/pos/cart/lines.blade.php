{{--
  Cart lines (shared by the tablet pane and the phone cart screen).
  Expects: $lines (cartLines->values()), $totals, $issues (orderIssues()), $variant ('pane'|'screen').
  Prices come from $totals['products'][$i] (same order as the lines). Tap a line → line-editor sheet.
--}}
@php
  $imageSize = $variant === 'screen' ? 'h-16 w-16' : 'h-12 w-12';
@endphp
<ul class="divide-y divide-pos-border" data-test="pos-cart-lines">
  @foreach ($lines as $i => $line)
    @php
      $p = $totals['products'][$i] ?? null;
      $linePrice = (float) ($p['price'] ?? $line->price);
      $lineDiscount = (float) ($line->discount_price ?? 0);
      $qty = (float) $line->qty;
      $unitPrice = $qty > 0 ? $linePrice / $qty : 0;
      $unitLabel = $line->priceUnit?->unit ?? $line->product?->unit;
      $issue = $issues['lines.' . $line->id] ?? null;
      $editor = [
          'id' => $line->id,
          'name' => $line->product?->name,
          'qty' => $qty,
          'discount' => $lineDiscount,
          'note' => (string) ($line->note ?? ''),
          'priceUnitId' => $line->price_unit_id ? (int) $line->price_unit_id : null,
          'baseUnit' => $line->product?->unit,
          'basePrice' => (float) ($line->product?->selling_price ?? 0),
          'units' => ($line->product?->priceUnits ?? collect())
              ->map(fn ($u) => ['id' => $u->id, 'unit' => $u->unit, 'price' => (float) $u->selling_price])
              ->values()
              ->all(),
      ];
    @endphp
    <li wire:key="pos-line-{{ $variant }}-{{ $line->id }}" class="flex gap-3 py-3" data-test="pos-line-{{ $line->id }}">
      <button type="button" class="shrink-0" @click="$dispatch('pos-line-edit', @js($editor)); sheet = 'line-editor'"
        aria-label="{{ __('Edit') }}">
        <img src="{{ $line->product?->hero_image }}" alt="" loading="lazy"
          class="{{ $imageSize }} border border-pos-border bg-pos-fill object-cover">
      </button>

      <div class="min-w-0 flex-1">
        <button type="button" class="block w-full text-left"
          @click="$dispatch('pos-line-edit', @js($editor)); sheet = 'line-editor'">
          <span class="block truncate font-semibold">{{ $line->product?->name }}</span>
          <span class="block text-xs text-pos-muted pos-num">
            {{ price_format($unitPrice) }}{{ $unitLabel ? ' / ' . $unitLabel : '' }}
          </span>
          @if ($line->note)
            <span class="block truncate text-xs text-pos-muted">{{ $line->note }}</span>
          @endif
          @if ($lineDiscount > 0)
            <span class="block text-xs pos-num {{ $issue ? 'text-pos-danger' : 'text-pos-success' }}">
              {{ __('Discount') }} -{{ price_format($lineDiscount) }}
            </span>
          @endif
        </button>

        <div class="mt-2 flex items-end justify-between gap-2">
          <div class="text-sm font-semibold pos-num">
            @if ($lineDiscount > 0 && ! $issue)
              <span class="block text-xs font-normal text-pos-muted line-through">{{ price_format($linePrice) }}</span>
            @endif
            {{ price_format(max(0, $linePrice - $lineDiscount)) }}
          </div>

          {{-- Qty stepper: −, direct entry, + --}}
          <div class="flex items-center border border-pos-input-border" x-data="{ qty: @js($qty) }"
            wire:key="pos-qty-{{ $variant }}-{{ $line->id }}-{{ $qty }}"
            wire:loading.class="opacity-60"
            wire:target="incrementLine({{ $line->id }}), decrementLine({{ $line->id }}), setLineQty">
            <button type="button" class="flex h-9 w-9 items-center justify-center text-pos-primary active:bg-pos-fill"
              wire:click="decrementLine({{ $line->id }})" wire:loading.attr="disabled"
              aria-label="{{ __('Decrease') }}" data-test="pos-line-dec">
              <x-filament::icon icon="heroicon-m-minus" class="h-4 w-4" />
            </button>
            <input type="number" inputmode="decimal" min="0" step="any" x-model="qty"
              class="h-9 w-12 border-0 border-x border-pos-input-border bg-transparent p-0 text-center text-sm pos-num focus:ring-0"
              @change="if (Number(qty) !== @js($qty)) $wire.setLineQty({{ $line->id }}, Number(qty) || 0)"
              @keydown.enter.prevent="$event.target.blur()" aria-label="{{ __('Qty') }}">
            <button type="button" class="flex h-9 w-9 items-center justify-center text-pos-primary active:bg-pos-fill"
              wire:click="incrementLine({{ $line->id }})" wire:loading.attr="disabled"
              aria-label="{{ __('Increase') }}" data-test="pos-line-inc">
              <x-filament::icon icon="heroicon-m-plus" class="h-4 w-4" />
            </button>
          </div>
        </div>

        @if ($issue)
          <p class="mt-1 text-xs text-pos-danger" data-test="pos-line-issue">{{ $issue }}</p>
        @endif
      </div>
    </li>
  @endforeach
</ul>
