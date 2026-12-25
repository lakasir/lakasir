{{--
  Floating action button above the bottom nav. <x-ui.fab :label="__('New product')" :href="route('app.products.create')" />
--}}
@props([
    'label',
    'href',
])
@php
  $classes = [
      'fixed right-4 z-20 inline-flex h-14 w-14 items-center justify-center rounded-full bg-pos-primary text-white shadow-lg active:brightness-90',
      'bottom-[calc(var(--app-nav-height)+env(safe-area-inset-bottom)+1rem)] pos:bottom-6 pos:right-6',
  ];
@endphp
<a href="{{ $href }}" wire:navigate aria-label="{{ $label }}" {{ $attributes->class($classes) }} data-test="fab">
  <x-ui.icon name="heroicon-m-plus" class="h-6 w-6" />
</a>
