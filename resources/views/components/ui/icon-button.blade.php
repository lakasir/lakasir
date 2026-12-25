{{--
  <x-ui.icon-button icon="heroicon-m-trash" label="Delete" variant="danger" wire:click="confirmDelete(1)" />
  variant: ghost (default) | primary | danger | secondary   size: sm | md   href → <a wire:navigate>
--}}
@props([
    'icon',
    'label',
    'variant' => 'ghost',
    'size' => 'md',
    'href' => null,
])
@php
  $classes = [
      'inline-flex shrink-0 items-center justify-center transition-colors focus:outline-none focus-visible:ring-2 focus-visible:ring-pos-primary disabled:opacity-50',
      'h-9 w-9' => $size === 'sm',
      'h-10 w-10' => $size === 'md',
      'text-pos-muted hover:bg-pos-fill hover:text-pos-text' => $variant === 'ghost',
      'rounded-full bg-pos-primary text-white' => $variant === 'primary',
      'text-pos-danger hover:bg-pos-fill' => $variant === 'danger',
      'border border-pos-border bg-pos-surface text-pos-text hover:bg-pos-fill' => $variant === 'secondary',
  ];
@endphp
@if ($href)
  <a href="{{ $href }}" wire:navigate title="{{ $label }}" aria-label="{{ $label }}"
    {{ $attributes->class($classes) }}>
    <x-ui.icon :name="$icon" class="h-5 w-5" />
  </a>
@else
  <button type="button" title="{{ $label }}" aria-label="{{ $label }}" {{ $attributes->class($classes) }}>
    <x-ui.icon :name="$icon" class="h-5 w-5" />
  </button>
@endif
