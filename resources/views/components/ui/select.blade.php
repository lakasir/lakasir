{{--
  <x-ui.select wire:model="form.category_id" label="Category" :options="$categories" placeholder="Choose" />
  options: [value => label] (or pass <option>s in the slot).
--}}
@props([
    'label' => null,
    'hint' => null,
    'error' => null,
    'required' => false,
    'options' => [],
    'placeholder' => null,
])
@php
  $model = $attributes->wire('model')->value();
  $errorKey = $error ?? $model;
  $id = $attributes->get('id') ?? ($model ? 'f-' . str_replace('.', '-', $model) : null);
  $invalid = $errorKey && $errors->has($errorKey);
@endphp
<x-ui.field :label="$label" :for="$id" :error="$errorKey" :hint="$hint" :required="$required">
  <select @if ($id) id="{{ $id }}" @endif @required($required)
    {{ $attributes->except('id')->class([
        'block h-11 w-full border bg-pos-surface pl-3 pr-9 text-sm text-pos-text focus:border-pos-primary focus:ring-0',
        'border-pos-danger' => $invalid,
        'border-pos-input-border' => !$invalid,
    ]) }}>
    @if ($placeholder !== null)
      <option value="">{{ $placeholder }}</option>
    @endif
    @foreach ($options as $value => $optionLabel)
      <option value="{{ $value }}">{{ $optionLabel }}</option>
    @endforeach
    {{ $slot }}
  </select>
</x-ui.field>
