{{--
  <x-ui.money :amount="$selling->total_price" />           shop currency + user locale (price_format)
  <x-ui.money :amount="-5000" signed />                    colours: negative red, positive green when signed
  <x-ui.money :amount="1250000" abbreviate />              1.3M (Number::abbreviate, like the Filament stats)
--}}
@props([
    'amount' => 0,
    'signed' => false,
    'abbreviate' => false,
])
@php
  $amount = (float) $amount;
  $text = $abbreviate ? \Illuminate\Support\Number::abbreviate($amount, maxPrecision: 1) : price_format($amount);
@endphp
<span {{ $attributes->class([
    'pos-num whitespace-nowrap',
    'text-pos-danger' => $signed && $amount < 0,
    'text-pos-success' => $signed && $amount > 0,
]) }}>{{ $signed && $amount > 0 ? '+' : '' }}{{ $text }}</span>
