{{-- Tablet order pane (always visible at 840px and up): lines, order rows, summary, Pay. Owner: cart area. --}}
@php
  $lines = $this->cartLines->values();
  $totals = $this->totals;
  $issues = $this->orderIssues();
  $variant = 'pane';
@endphp
<div class="flex h-full min-h-0 flex-col" data-test="pos-pane">
  <div class="flex items-center gap-2 border-b border-pos-border px-4 py-3">
    <h2 class="flex-1 text-lg font-bold">{{ __('Order details') }}</h2>
    @if ($lines->isNotEmpty())
      <button type="button" class="p-1 text-pos-muted hover:text-pos-danger" @click="sheet = 'clear-cart'"
        title="{{ __('Clear cart') }}" aria-label="{{ __('Clear cart') }}" data-test="pos-clear-cart">
        <x-filament::icon icon="heroicon-m-trash" class="h-5 w-5" />
      </button>
    @endif
  </div>

  @if ($lines->isEmpty())
    <div class="flex flex-1 flex-col items-center justify-center gap-2 px-6 text-center" data-test="pos-pane-empty">
      <x-filament::icon icon="heroicon-o-shopping-bag" class="h-14 w-14 text-pos-input-border" />
      <p class="text-lg text-pos-muted">{{ __('No items yet') }}</p>
      <p class="text-sm text-pos-muted">{{ __('Tap a product or scan a barcode to add it.') }}</p>
    </div>
  @else
    <div class="min-h-0 flex-1 overflow-y-auto px-4">
      @include('filament.tenant.pages.pos.cart.lines')
      <div class="pb-4 pt-2">
        @include('filament.tenant.pages.pos.cart.summary')
      </div>
    </div>
  @endif

  <div class="border-t border-pos-border px-4 py-3 pb-[max(0.75rem,env(safe-area-inset-bottom))]">
    @include('filament.tenant.pages.pos.cart.pay-button', [
        'label' => $lines->isEmpty() ? __('Pay') : __('Pay') . ' ' . price_format((float) $totals['amount_due']),
        'blocked' => $lines->isEmpty() || $issues !== [],
    ])
  </div>
</div>
