{{--
  <x-ui.avatar :src="$product->hero_image" :name="$product->name" size="md" />  size: sm | md | lg; falls back to the initial.
  bind-src / bind-name: Alpine expressions instead (local-first cashier rows).
--}}
@props([
    'src' => null,
    'name' => '',
    'size' => 'md',
    'round' => false,
    'bindSrc' => null,
    'bindName' => null,
])
@php
  $initial = mb_strtoupper(mb_substr(trim((string) $name), 0, 1)) ?: '?';
  $sizeClass = ['sm' => 'h-9 w-9 text-sm', 'md' => 'h-12 w-12 text-lg', 'lg' => 'h-16 w-16 text-2xl'][$size] ?? 'h-12 w-12 text-lg';
@endphp
<span {{ $attributes->class([
    'relative inline-flex shrink-0 items-center justify-center overflow-hidden bg-pos-primary-soft font-bold text-pos-primary',
    $sizeClass,
    'rounded-full' => $round,
]) }}>
  @if ($bindName)
    <span x-text="(String({{ $bindName }} || '').trim().charAt(0) || '?').toUpperCase()"></span>
  @else
    {{ $initial }}
  @endif
  @if ($bindSrc)
    <template x-if="{{ $bindSrc }}">
      <img :src="{{ $bindSrc }}" alt="" loading="lazy" class="absolute inset-0 h-full w-full object-cover" onerror="this.remove()">
    </template>
  @elseif ($src)
    <img src="{{ $src }}" alt="" loading="lazy" class="absolute inset-0 h-full w-full object-cover" onerror="this.remove()">
  @endif
</span>
