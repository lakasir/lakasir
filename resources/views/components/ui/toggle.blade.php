{{-- <x-ui.toggle wire:model.live="form.is_active" label="Active" description="Shown in the POS" /> --}}
@props([
    'label' => null,
    'description' => null,
    'error' => null,
])
@php
  $model = $attributes->wire('model')->value();
  $id = $attributes->get('id') ?? ($model ? 't-' . str_replace('.', '-', $model) : 't-' . uniqid());
@endphp
<div>
  <label for="{{ $id }}" class="flex min-h-11 cursor-pointer items-center gap-3">
    <span class="min-w-0 flex-1">
      @if ($label)
        <span class="block text-sm font-medium">{{ $label }}</span>
      @endif
      @if ($description)
        <span class="block text-xs text-pos-muted">{{ $description }}</span>
      @endif
    </span>
    <span class="relative inline-flex shrink-0">
      <input type="checkbox" id="{{ $id }}" {{ $attributes->except('id')->class(['peer sr-only']) }} />
      <span
        class="h-6 w-11 rounded-full bg-pos-input-border transition-colors peer-checked:bg-pos-primary peer-focus-visible:ring-2 peer-focus-visible:ring-pos-primary peer-disabled:opacity-50"></span>
      <span
        class="absolute left-0.5 top-0.5 h-5 w-5 rounded-full bg-white shadow transition-transform peer-checked:translate-x-5"></span>
    </span>
  </label>
  @if ($error ?? $model)
    @error($error ?? $model)
      <p class="mt-1 text-xs text-pos-danger">{{ $message }}</p>
    @enderror
  @endif
</div>
