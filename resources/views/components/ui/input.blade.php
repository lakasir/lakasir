{{--
  <x-ui.input wire:model="form.name" label="Name" required />
  Props: label, hint, type, suffix (text).
  Every other attribute goes on the <input>.
--}}
@props([
    'label' => null,
    'hint' => null,
    'type' => 'text',
    'suffix' => null,
    'required' => false,
])
@php
  $model = $attributes->wire('model')->value();
  $id = $attributes->get('id') ?? ($model ? 'f-' . str_replace('.', '-', $model) : null);
  $invalid = $model && $errors->has($model);
@endphp
<x-ui.field :label="$label" :for="$id" :error="$model" :hint="$hint" :required="$required">
  <div @class([
      'flex h-11 items-center border bg-pos-surface focus-within:border-pos-primary',
      'border-pos-danger' => $invalid,
      'border-pos-input-border' => !$invalid,
  ])>
    <input type="{{ $type }}" @if ($id) id="{{ $id }}" @endif @required($required)
      {{ $attributes->except('id')->class(['h-full min-w-0 flex-1 border-0 bg-transparent px-3 text-sm text-pos-text placeholder:text-pos-muted focus:ring-0 disabled:opacity-60']) }} />
    @if ($suffix)
      <span class="pr-3 text-sm text-pos-muted">{{ $suffix }}</span>
    @endif
    {{ $trailing ?? '' }}
  </div>
</x-ui.field>
