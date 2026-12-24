{{--
  <x-ui.chip>Cash</x-ui.chip>                                          static
  <x-ui.chip :active="$filters['category'] == $c->id" wire:click="$set('filters.category', {{ $c->id }})">{{ $c->name }}</x-ui.chip>
  <x-ui.chip removable wire:click="$set('filters.status', null)">Paid</x-ui.chip>   (shows ×)
  A chip with wire:click or @click renders as a button (filter chip).
--}}
@props(['active' => false, 'removable' => false, 'icon' => null])
@php
  $clickable = $attributes->has('wire:click') || $attributes->has('@click') || $attributes->has('x-on:click');
  $tag = $clickable ? 'button' : 'span';
@endphp
<{{ $tag }} @if ($clickable) type="button" aria-pressed="{{ $active ? 'true' : 'false' }}" @endif
  {{ $attributes->class([
      'inline-flex h-9 shrink-0 items-center gap-1.5 whitespace-nowrap px-4 text-sm transition-colors',
      'bg-pos-primary font-semibold text-white' => $active,
      'bg-pos-fill text-pos-muted hover:text-pos-text' => !$active,
  ]) }}>
  @if ($icon)
    <x-ui.icon :name="$icon" class="h-4 w-4" />
  @endif
  {{ $slot }}
  @if ($removable)
    <x-ui.icon name="heroicon-m-x-mark" class="-mr-1 h-4 w-4" />
  @endif
</{{ $tag }}>
