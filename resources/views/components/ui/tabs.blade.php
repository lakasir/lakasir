{{--
  Tabs bound to a Livewire property, or links.
  <x-ui.tabs wire:model.live="filters.status" :options="['' => __('All'), 'paid' => __('Paid'), 'unpaid' => __('Unpaid')]" />
  <x-ui.tabs variant="segmented" wire:model.live="period" :options="['today' => __('Today'), 'week' => __('Week')]" />
  <x-ui.tabs :links="[route('app.reports.selling') => __('Selling'), route('app.reports.product') => __('Product')]" />
  variant: underline (default, scrolls horizontally, the active tab is scrolled into view) | segmented (equal width, boxed).
  links: the tab whose URL is the current page (path, query ignored) is active.
  model: an assignable Alpine expression instead of wire:model (local-first cashier).
--}}
@props([
    'options' => [],
    'links' => [],
    'variant' => 'underline',
    'model' => null,
])
@php
  $wireModel = $attributes->wire('model');
  $alpine = $model;
  $model = $alpine ?: $wireModel->value();
  $live = $wireModel->hasModifier('live');
  $segmented = $variant === 'segmented';
  $base = $segmented
      ? 'flex-1 h-9 px-3 text-sm font-medium transition-colors'
      : 'h-11 shrink-0 whitespace-nowrap border-b-2 px-3 text-sm font-medium transition-colors inline-flex items-center';
  $on = $segmented ? 'bg-pos-surface text-pos-text shadow-sm dark:bg-gray-700' : 'border-pos-primary text-pos-primary';
  $off = $segmented ? 'text-pos-muted' : 'border-transparent text-pos-muted hover:text-pos-text';
  $center = 'center() { const tab = this.$root.querySelector(\'[aria-selected=true]\'); if (tab) this.$root.scrollLeft = tab.offsetLeft - (this.$root.clientWidth - tab.offsetWidth) / 2 }';
  $current = url()->current();
@endphp
<div {{ $attributes->whereDoesntStartWith('wire:model')->class([
    'flex',
    'gap-1 bg-pos-fill p-1' => $segmented,
    'app-scroll-x relative overflow-x-auto border-b border-pos-border' => !$segmented,
]) }}
  role="tablist"
  @if ($alpine)
    x-data="{ get value() { return {{ $alpine }} }, set value(v) { {{ $alpine }} = v }, {{ $center }} }"
  @elseif ($model)
    x-data="{ get value() { return this.$wire.get(@js($model)) }, set value(v) { this.$wire.set(@js($model), v, @js($live)) }, {{ $center }} }"
  @else
    x-data="{ {{ $center }} }"
  @endif
  @unless ($segmented) x-init="$nextTick(() => center())" @endunless>
  @if ($model)
    @foreach ($options as $value => $label)
      <button type="button" role="tab" @click="value = @js((string) $value); $nextTick(() => center())"
        :aria-selected="String(value ?? '') === @js((string) $value)"
        :class="String(value ?? '') === @js((string) $value) ? @js($on) : @js($off)" class="{{ $base }}"
        data-test="tab-{{ $value === '' ? 'all' : $value }}">{{ $label }}</button>
    @endforeach
  @else
    @foreach ($links as $href => $label)
      @php($active = rtrim(strtok($href, '?'), '/') === rtrim($current, '/'))
      <a href="{{ $href }}" wire:navigate role="tab" aria-selected="{{ $active ? 'true' : 'false' }}"
        @if ($active) aria-current="page" @endif class="{{ $base }} {{ $active ? $on : $off }}">{{ $label }}</a>
    @endforeach
  @endif
</div>
