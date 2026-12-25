{{--
  <x-ui.card :title="__('Today')"> ... <x-slot:footer>...</x-slot:footer></x-ui.card>
  padding=false for edge-to-edge content (a list inside a card). href makes the whole card a link.
--}}
@props([
    'title' => null,
    'padding' => true,
    'href' => null,
])
@php
  $tag = $href ? 'a' : 'div';
@endphp
<{{ $tag }} @if ($href) href="{{ $href }}" wire:navigate @endif
  {{ $attributes->class(['block border border-pos-border bg-pos-surface', 'hover:bg-pos-fill' => $href]) }}>
  @if ($title || isset($header))
    <div class="flex items-center gap-2 border-b border-pos-border px-4 py-3">
      <h3 class="min-w-0 flex-1 truncate text-sm font-semibold">{{ $title }}</h3>
      {{ $header ?? '' }}
    </div>
  @endif
  <div @class(['p-4' => $padding])>
    {{ $slot }}
  </div>
  @isset($footer)
    <div class="border-t border-pos-border px-4 py-3">{{ $footer }}</div>
  @endisset
</{{ $tag }}>
