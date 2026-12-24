{{--
  Tabs bound to a Livewire property, or links.
  <x-ui.tabs wire:model.live="filters.status" :options="['' => __('All'), 'paid' => __('Paid'), 'unpaid' => __('Unpaid')]" />
  <x-ui.tabs variant="segmented" wire:model.live="period" :options="['today' => __('Today'), 'week' => __('Week')]" />
  <x-ui.tabs :links="[route('app.reports.selling') => __('Selling'), route('app.reports.product') => __('Product')]" />
  variant: underline (default, scrolls horizontally) | segmented (equal width, boxed).
--}}
@props(['options' => [], 'links' => [], 'variant' => 'underline'])
@php
  $wireModel = $attributes->wire('model');
  $model = $wireModel->value();
  $live = $wireModel->hasModifier('live');
  $segmented = $variant === 'segmented';
  $base = $segmented
      ? 'flex-1 h-9 px-3 text-sm font-medium transition-colors'
      : 'h-11 shrink-0 whitespace-nowrap border-b-2 px-3 text-sm font-medium transition-colors';
  $on = $segmented ? 'bg-pos-surface text-pos-text shadow-sm dark:bg-gray-700' : 'border-pos-primary text-pos-primary';
  $off = $segmented ? 'text-pos-muted' : 'border-transparent text-pos-muted hover:text-pos-text';
@endphp
<div {{ $attributes->whereDoesntStartWith('wire:model')->class([
    'flex',
    'gap-1 bg-pos-fill p-1' => $segmented,
    'app-scroll-x overflow-x-auto border-b border-pos-border' => !$segmented,
]) }}
  role="tablist" @if ($model) x-data="{ get value() { return this.$wire.get(@js($model)) }, set value(v) { this.$wire.set(@js($model), v, @js($live)) } }" @endif>
  @if ($model)
    @foreach ($options as $value => $label)
      <button type="button" role="tab" @click="value = @js((string) $value)"
        :aria-selected="String(value ?? '') === @js((string) $value)"
        :class="String(value ?? '') === @js((string) $value) ? @js($on) : @js($off)" class="{{ $base }}"
        data-test="tab-{{ $value === '' ? 'all' : $value }}">{{ $label }}</button>
    @endforeach
  @else
    @foreach ($links as $href => $label)
      <a href="{{ $href }}" wire:navigate role="tab" wire:current.exact="{{ $on }}" class="{{ $base }} {{ $off }}">{{ $label }}</a>
    @endforeach
  @endif
</div>
