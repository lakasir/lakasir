{{--
  An initial price (cost) protected by SecuresInitialPrice. Locked: a mask, or with `unlock` a "Show" button
  opening the unlock-initial-price sheet (only outside links/buttons). Unlocked: <x-ui.money> (or `value` as is).
  <x-ui.initial-price :amount="$detail->cost" :locked="$locked" unlock />
  <x-ui.initial-price :value="$row['cost']" :locked="$locked" />
--}}
@props([
    'amount' => null,
    'value' => null,
    'locked' => false,
    'unlock' => false,
])
@if ($locked && $unlock)
  <button type="button" x-on:click="$dispatch('app-open-sheet', { name: 'unlock-initial-price' })"
    {{ $attributes->merge(['data-test' => 'unlock-initial-price'])->class(['inline-flex items-center gap-1 text-pos-primary']) }}>
    <x-ui.icon name="heroicon-m-lock-closed" class="h-4 w-4" /> {{ __('Show') }}
  </button>
@elseif ($locked)
  <span {{ $attributes->merge(['data-test' => 'initial-price-masked'])->class(['inline-flex items-center gap-1 text-pos-muted']) }}
    title="{{ __('Show initial price') }}">
    <x-ui.icon name="heroicon-m-lock-closed" class="h-3.5 w-3.5" /><span aria-hidden="true">••••••</span>
  </span>
@elseif ($value !== null)
  <span {{ $attributes }}>{{ $value }}</span>
@else
  <x-ui.money :amount="$amount" {{ $attributes }} />
@endif
