{{--
  <x-ui.empty-state icon="heroicon-o-archive-box" :title="__('No products yet')" :description="__('Add your first product.')">
    <x-ui.button :href="route('app.products.create')">{{ __('New product') }}</x-ui.button>
  </x-ui.empty-state>
  compact: smaller padding, for a section of a detail screen.
--}}
@props([
    'icon' => 'heroicon-o-inbox',
    'title',
    'description' => null,
    'compact' => false,
])
<div {{ $attributes->class([
    'flex flex-col items-center px-6 text-center',
    'py-12' => !$compact,
    'border border-pos-border bg-pos-surface py-8' => $compact,
]) }} data-test="empty-state">
  <span @class([
      'flex items-center justify-center rounded-full bg-pos-primary-soft text-pos-primary',
      'h-14 w-14' => !$compact,
      'h-11 w-11' => $compact,
  ])>
    <x-ui.icon :name="$icon" :class="$compact ? 'h-6 w-6' : 'h-7 w-7'" />
  </span>
  <p @class([
      'font-semibold',
      'mt-4 text-base' => !$compact,
      'mt-3 text-sm' => $compact,
  ])>{{ $title }}</p>
  @if ($description)
    <p class="mt-1 max-w-xs text-sm text-pos-muted">{{ $description }}</p>
  @endif
  @if (trim($slot) !== '')
    <div class="mt-5">{{ $slot }}</div>
  @endif
</div>
