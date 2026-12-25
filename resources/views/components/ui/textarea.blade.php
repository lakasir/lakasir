{{-- <x-ui.textarea wire:model="form.note" label="Note" rows="3" /> --}}
@props([
    'label' => null,
    'hint' => null,
    'error' => null,
    'required' => false,
    'rows' => 3,
])
@php
  $model = $attributes->wire('model')->value();
  $errorKey = $error ?? $model;
  $id = $attributes->get('id') ?? ($model ? 'f-' . str_replace('.', '-', $model) : null);
  $invalid = $errorKey && $errors->has($errorKey);
@endphp
<x-ui.field :label="$label" :for="$id" :error="$errorKey" :hint="$hint" :required="$required">
  <textarea rows="{{ $rows }}" @if ($id) id="{{ $id }}" @endif @required($required)
    {{ $attributes->except('id')->class([
        'block w-full border bg-pos-surface px-3 py-2.5 text-sm text-pos-text placeholder:text-pos-muted focus:border-pos-primary focus:ring-0',
        'border-pos-danger' => $invalid,
        'border-pos-input-border' => !$invalid,
    ]) }}></textarea>
</x-ui.field>
