{{-- Phone full-screen cart (shown when screen === 'cart'). Owner: cart area. --}}
@php
  $lines = $this->cartLines->values();
  $totals = $this->totals;
  $issues = $this->orderIssues();
  $variant = 'screen';
@endphp
<div class="flex items-center gap-2 border-b border-pos-border bg-pos-surface px-2 h-14 shrink-0">
  <button type="button" class="p-2 text-pos-muted hover:text-pos-text" @click="screen = 'catalog'"
    aria-label="{{ __('Back') }}" data-test="pos-cart-back">
    <x-filament::icon icon="heroicon-m-arrow-left" class="h-5 w-5" />
  </button>
  <h2 class="flex-1 text-base font-semibold">{{ __('Cart') }}</h2>
  @if ($lines->isNotEmpty())
    <button type="button" class="p-2 text-pos-muted hover:text-pos-danger" @click="sheet = 'clear-cart'"
      aria-label="{{ __('Clear cart') }}" title="{{ __('Clear cart') }}">
      <x-filament::icon icon="heroicon-m-trash" class="h-5 w-5" />
    </button>
  @endif
</div>

@if ($lines->isEmpty())
  <div class="flex flex-1 flex-col items-center justify-center gap-3 px-6 text-center">
    <x-filament::icon icon="heroicon-o-shopping-bag" class="h-16 w-16 text-pos-input-border" />
    <p class="text-lg text-pos-muted">{{ __('The cart is empty') }}</p>
    <button type="button" class="flex h-11 items-center gap-2 border border-pos-primary px-6 font-semibold text-pos-primary"
      @click="screen = 'catalog'">
      <x-filament::icon icon="heroicon-m-plus" class="h-5 w-5" />
      {{ __('Add more') }}
    </button>
  </div>
@else
  <div class="min-h-0 flex-1 overflow-y-auto bg-pos-surface px-4">
    @include('filament.tenant.pages.pos.cart.lines')
    <button type="button" class="mb-4 mt-1 flex h-11 w-full items-center justify-center gap-2 border border-pos-primary font-semibold text-pos-primary"
      @click="screen = 'catalog'" data-test="pos-cart-add-more">
      <x-filament::icon icon="heroicon-m-plus" class="h-5 w-5" />
      {{ __('Add more') }}
    </button>
    <div class="pb-4">
      @include('filament.tenant.pages.pos.cart.summary')
    </div>
  </div>

  <div class="shrink-0 border-t border-pos-border bg-pos-surface px-4 py-3 pb-[max(0.75rem,env(safe-area-inset-bottom))]">
    @include('filament.tenant.pages.pos.cart.pay-button', [
        'label' => __('Continue to payment'),
        'blocked' => $issues !== [],
    ])
  </div>
@endif
