{{--
  <x-ui.section-header :title="__('Best sellers today')" :action-label="__('See all')" :action-href="route('app.reports.index')" />
  Or put buttons in the default slot.
--}}
@props([
    'title',
    'description' => null,
    'actionLabel' => null,
    'actionHref' => null,
])
<div {{ $attributes->class(['flex items-end gap-3']) }}>
  <div class="min-w-0 flex-1">
    <h2 class="text-[11px] font-semibold uppercase tracking-[0.1em] text-pos-muted">{{ $title }}</h2>
    @if ($description)
      <p class="mt-0.5 text-xs text-pos-muted">{{ $description }}</p>
    @endif
  </div>
  @if ($actionLabel && $actionHref)
    <a href="{{ $actionHref }}" wire:navigate class="text-sm font-medium text-pos-primary">{{ $actionLabel }}</a>
  @endif
  {{ $slot }}
</div>
