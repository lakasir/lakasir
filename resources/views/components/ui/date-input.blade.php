{{--
  <x-ui.date-input wire:model.live="filters.from" label="From" />
  type: date (default) | datetime-local | time | month. Native pickers on phones.
--}}
@props([
    'label' => null,
    'hint' => null,
    'error' => null,
    'required' => false,
    'type' => 'date',
])
<x-ui.input :type="$type" :label="$label" :hint="$hint" :error="$error" :required="$required" {{ $attributes }} />
