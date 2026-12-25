{{--
  <x-ui.stat :label="__('Today total revenue')" :value="price_format($today)" :description="'12% ' . __('increase')" trend="up" />
  trend: up (green) | down (red) | flat (amber) | null. icon: optional leading icon.
--}}
@props([
    'label',
    'value',
    'description' => null,
    'trend' => null,
    'icon' => null,
])
@php
  $trendIcon = ['up' => 'heroicon-m-arrow-trending-up', 'down' => 'heroicon-m-arrow-trending-down', 'flat' => 'heroicon-m-minus'][$trend] ?? null;
  $trendClass = ['up' => 'text-pos-success', 'down' => 'text-pos-danger', 'flat' => 'text-pos-warning'][$trend] ?? 'text-pos-muted';
@endphp
<div {{ $attributes->class(['border border-pos-border bg-pos-surface p-4']) }}>
  <div class="flex items-center gap-2 text-xs font-medium text-pos-muted">
    @if ($icon)
      <x-ui.icon :name="$icon" class="h-4 w-4" />
    @endif
    <span class="truncate">{{ $label }}</span>
  </div>
  <p class="pos-num mt-1 truncate text-xl font-semibold">{{ $value }}</p>
  @if ($description)
    <p class="mt-1 flex items-center gap-1 text-xs {{ $trendClass }}">
      @if ($trendIcon)
        <x-ui.icon :name="$trendIcon" class="h-4 w-4" />
      @endif
      <span class="truncate">{{ $description }}</span>
    </p>
  @endif
  {{ $slot }}
</div>
