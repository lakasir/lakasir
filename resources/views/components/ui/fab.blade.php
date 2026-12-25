{{--
  Floating action button above the bottom nav. <x-ui.fab icon="heroicon-m-plus" :label="__('New product')" :href="route('app.products.create')" />
  Or wire:click instead of href. extended: shows the label next to the icon.
--}}
@props([
    'icon' => 'heroicon-m-plus',
    'label',
    'href' => null,
    'extended' => false,
])
@php
  $classes = [
      'fixed right-4 z-20 inline-flex h-14 items-center justify-center gap-2 bg-pos-primary text-white shadow-lg active:brightness-90',
      'bottom-[calc(var(--app-nav-height)+env(safe-area-inset-bottom)+1rem)] pos:bottom-6 pos:right-6',
      'rounded-full w-14' => !$extended,
      'px-5 text-sm font-semibold' => $extended,
  ];
@endphp
@if ($href)
  <a href="{{ $href }}" wire:navigate aria-label="{{ $label }}" {{ $attributes->class($classes) }} data-test="fab">
    <x-ui.icon :name="$icon" class="h-6 w-6" />
    @if ($extended)
      <span>{{ $label }}</span>
    @endif
  </a>
@else
  <button type="button" aria-label="{{ $label }}" {{ $attributes->class($classes) }} data-test="fab">
    <x-ui.icon :name="$icon" class="h-6 w-6" />
    @if ($extended)
      <span>{{ $label }}</span>
    @endif
  </button>
@endif
