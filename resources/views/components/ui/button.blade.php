{{--
  <x-ui.button wire:click="save" loading>Save</x-ui.button>
  <x-ui.button variant="secondary" :href="route('app.products.create')" icon="heroicon-m-plus">New</x-ui.button>
  variant: primary | secondary | danger | ghost | danger-ghost (red text, the danger zone)      size: sm | md | lg      block: full width
  loading: true (uses the wire:click / wire:submit target) or a target string ("save", "delete(5)").
  href renders an <a wire:navigate>; navigate=false for a full page load.
--}}
@props([
    'variant' => 'primary',
    'size' => 'md',
    'type' => 'button',
    'href' => null,
    'navigate' => true,
    'icon' => null,
    'iconTrailing' => null,
    'block' => false,
    'loading' => false,
    'disabled' => false,
])
@php
  $target = $loading === true
      ? ($attributes->wire('click')->value() ?: $attributes->wire('submit')->value() ?: null)
      : ($loading ?: null);
  $classes = [
      'inline-flex shrink-0 items-center justify-center gap-2 font-semibold transition-colors select-none',
      'focus:outline-none focus-visible:ring-2 focus-visible:ring-pos-primary focus-visible:ring-offset-1',
      'disabled:cursor-not-allowed disabled:opacity-50',
      'w-full' => $block,
      'h-9 px-3 text-sm' => $size === 'sm',
      'h-11 px-4 text-sm' => $size === 'md',
      'h-12 px-5 text-base' => $size === 'lg',
      'bg-pos-primary text-white hover:brightness-95 active:brightness-90' => $variant === 'primary',
      'border border-pos-primary bg-pos-surface text-pos-primary hover:bg-pos-primary-soft' => $variant === 'secondary',
      'bg-pos-danger text-white hover:brightness-95 active:brightness-90' => $variant === 'danger',
      'bg-transparent text-pos-text hover:bg-pos-fill' => $variant === 'ghost',
      'bg-transparent text-pos-danger hover:bg-pos-danger/10' => $variant === 'danger-ghost',
  ];
  $iconClass = $size === 'lg' ? 'h-5 w-5' : 'h-4 w-4';
@endphp
@if ($href)
  <a href="{{ $href }}" @if ($navigate) wire:navigate @endif {{ $attributes->class($classes) }}>
    @if ($icon)
      <x-ui.icon :name="$icon" :class="$iconClass" />
    @endif
    {{ $slot }}
    @if ($iconTrailing)
      <x-ui.icon :name="$iconTrailing" :class="$iconClass" />
    @endif
  </a>
@else
  <button type="{{ $type }}" @disabled($disabled)
    @if ($target) wire:loading.attr="disabled" wire:target="{{ $target }}" @endif {{ $attributes->class($classes) }}>
    @if ($target)
      <x-ui.spinner wire:loading wire:target="{{ $target }}" :class="$iconClass" />
    @endif
    @if ($icon)
      <span @if ($target) wire:loading.remove wire:target="{{ $target }}" @endif class="inline-flex">
        <x-ui.icon :name="$icon" :class="$iconClass" />
      </span>
    @endif
    {{ $slot }}
    @if ($iconTrailing)
      <x-ui.icon :name="$iconTrailing" :class="$iconClass" />
    @endif
  </button>
@endif
