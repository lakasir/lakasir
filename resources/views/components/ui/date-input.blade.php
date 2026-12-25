{{--
  <x-ui.date-input wire:model.live="filters.from" label="From" />
  Native picker on phones.
--}}
@props([
    'label' => null,
    'required' => false,
])
<x-ui.input type="date" :label="$label" :required="$required" {{ $attributes }} />
