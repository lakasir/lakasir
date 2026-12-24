{{--
  <x-ui.input wire:model="form.name" label="Name" required />
  <x-ui.input wire:model.live.debounce.400ms="search" type="search" icon="heroicon-m-magnifying-glass" />
  Props: label, hint, error (defaults to the wire:model key), type, icon (leading), prefix / suffix (text).
  Every other attribute goes on the <input>.
--}}
@props([
    'label' => null,
    'hint' => null,
    'error' => null,
    'type' => 'text',
    'icon' => null,
    'prefix' => null,
    'suffix' => null,
    'required' => false,
])
@php
  $model = $attributes->wire('model')->value();
  $errorKey = $error ?? $model;
  $id = $attributes->get('id') ?? ($model ? 'f-' . str_replace('.', '-', $model) : null);
  $invalid = $errorKey && $errors->has($errorKey);
@endphp
<x-ui.field :label="$label" :for="$id" :error="$errorKey" :hint="$hint" :required="$required">
  <div @class([
      'flex h-11 items-center border bg-pos-surface focus-within:border-pos-primary',
      'border-pos-danger' => $invalid,
      'border-pos-input-border' => !$invalid,
  ])>
    @if ($icon)
      <x-ui.icon :name="$icon" class="ml-3 h-5 w-5 shrink-0 text-pos-muted" />
    @endif
    @if ($prefix)
      <span class="pl-3 text-sm text-pos-muted">{{ $prefix }}</span>
    @endif
    <input type="{{ $type }}" @if ($id) id="{{ $id }}" @endif @required($required)
      {{ $attributes->except('id')->class(['h-full min-w-0 flex-1 border-0 bg-transparent px-3 text-sm text-pos-text placeholder:text-pos-muted focus:ring-0 disabled:opacity-60']) }} />
    @if ($suffix)
      <span class="pr-3 text-sm text-pos-muted">{{ $suffix }}</span>
    @endif
    {{ $trailing ?? '' }}
  </div>
</x-ui.field>
