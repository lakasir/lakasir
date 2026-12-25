{{--
  <x-ui.money :amount="$selling->total_price" />           shop currency + user locale (price_format)
  <x-ui.money :amount="-5000" signed />                    colours: negative red, positive green when signed
--}}
@props([
    'amount' => 0,
    'signed' => false,
])
@php
  $amount = (float) $amount;
@endphp
<span {{ $attributes->class([
    'pos-num whitespace-nowrap',
    'text-pos-danger' => $signed && $amount < 0,
    'text-pos-success' => $signed && $amount > 0,
]) }}>{{ $signed && $amount > 0 ? '+' : '' }}{{ price_format($amount) }}</span>
