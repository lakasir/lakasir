{{--
  Scan-to-add field (purchasing items, stock opname items): square like <x-ui.input>, QR button opening the layout
  camera scanner, Enter (or the keyboard Go key, or a hardware scanner) calls `submit`. A camera code read after
  the QR button is put in the `wire:model` property and `submit` is called (same request).
  <x-ui.scan-input wire:model="barcode" submit="addByBarcode" :placeholder="__('Scan or type barcode / SKU')" continuous />
  Props: submit (Livewire method, required), placeholder, continuous (keep the camera open), add-label (optional
  trailing button that also calls submit). Other attributes go on the <input>.
--}}
@props([
    'submit',
    'placeholder' => null,
    'continuous' => false,
    'addLabel' => null,
])
@php
  $model = $attributes->wire('model')->value();
@endphp
<div class="flex items-center gap-2" data-test="scan-input"
  x-data="{ armed: false }" x-effect="if (sheet !== null && sheet !== 'barcode-scanner') armed = false"
  x-on:app-barcode-scanned.window="if (armed) { $wire.set(@js($model), $event.detail.code, false); $wire.call(@js($submit)); if (! @js((bool) $continuous)) armed = false }">
  <label class="relative min-w-0 flex-1">
    <span class="sr-only">{{ $placeholder ?? __('Scan barcode') }}</span>
    <x-ui.icon name="heroicon-m-magnifying-glass"
      class="pointer-events-none absolute left-3 top-1/2 h-5 w-5 -translate-y-1/2 text-pos-muted" />
    <input type="search" autocomplete="off" enterkeyhint="go" placeholder="{{ $placeholder ?? __('Scan or type barcode / SKU') }}"
      wire:keydown.enter.prevent="{{ $submit }}"
      {{ $attributes->class(['h-11 w-full rounded-none border border-pos-input-border bg-pos-surface pl-10 pr-10 text-sm text-pos-text placeholder:text-pos-muted focus:border-pos-primary focus:ring-0']) }} />
    <span wire:loading.delay wire:target="{{ $submit }}" class="absolute right-3 top-1/2 -translate-y-1/2 text-pos-muted">
      <x-ui.spinner class="h-4 w-4" />
    </span>
  </label>
  <button type="button" class="flex h-11 w-11 shrink-0 items-center justify-center text-pos-text hover:text-pos-primary"
    @click="armed = true; $dispatch('app-barcode-scan', { continuous: @js((bool) $continuous) })"
    title="{{ __('Scan barcode') }}" aria-label="{{ __('Scan barcode') }}" data-test="scan-input-camera">
    <x-ui.icon name="heroicon-o-qr-code" class="h-6 w-6" />
  </button>
  @if ($addLabel)
    <x-ui.button variant="secondary" wire:click="{{ $submit }}" :loading="$submit" data-test="scan-input-add">{{ $addLabel }}</x-ui.button>
  @endif
</div>
