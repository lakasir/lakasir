{{--
  <x-ui.search-bar wire:model.live.debounce.400ms="search" placeholder="Search products" scan="openScanner" />
  scan: true opens the camera scanner (window event `app-barcode-scan`; each code arrives as window event
  `app-barcode-scanned` {code}), or a Livewire method name called by the button. continuous: keep the
  scanner open after a code (POS). Omit scan for no button. Slot `actions`: extra buttons (filters).
--}}
@props([
    'placeholder' => null,
    'scan' => null,
    'continuous' => false,
])
@php
  $model = $attributes->wire('model')->value();
@endphp
<div class="flex items-center gap-2">
  <label class="relative flex-1">
    <span class="sr-only">{{ __('Search') }}</span>
    <x-ui.icon name="heroicon-m-magnifying-glass"
      class="pointer-events-none absolute left-3 top-1/2 h-5 w-5 -translate-y-1/2 text-pos-muted" />
    <input type="search" autocomplete="off" enterkeyhint="search" placeholder="{{ $placeholder ?? __('Search') }}"
      {{ $attributes->class(['h-11 w-full rounded-none border border-pos-input-border bg-pos-surface pl-10 pr-10 text-sm text-pos-text placeholder:text-pos-muted focus:border-pos-primary focus:ring-0']) }} />
    @if ($model)
      <span wire:loading.delay wire:target="{{ $model }}" class="absolute right-3 top-1/2 -translate-y-1/2 text-pos-muted">
        <x-ui.spinner class="h-4 w-4" />
      </span>
    @endif
  </label>
  @if ($scan)
    <button type="button" class="flex h-11 w-11 shrink-0 items-center justify-center text-pos-text hover:text-pos-primary"
      @if ($scan === true) @click="$dispatch('app-barcode-scan', { continuous: @js((bool) $continuous) })" @else wire:click="{{ $scan }}" @endif
      title="{{ __('Scan barcode') }}" aria-label="{{ __('Scan barcode') }}" data-test="search-scan">
      <x-ui.icon name="heroicon-o-qr-code" class="h-6 w-6" />
    </button>
  @endif
  {{ $actions ?? '' }}
</div>
