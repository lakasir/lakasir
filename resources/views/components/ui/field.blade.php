{{--
  Label + control + hint + validation error. Inputs use it themselves when given a label.
  <x-ui.field label="Name" for="name" error="form.name" hint="Shown on receipts" required> ... </x-ui.field>
  error: the validation key (default: none).
--}}
@props([
    'label' => null,
    'for' => null,
    'error' => null,
    'hint' => null,
    'required' => false,
])
<div {{ $attributes->class(['space-y-1.5']) }}>
  @if ($label)
    <label @if ($for) for="{{ $for }}" @endif class="block text-sm font-medium text-pos-text">
      {{ $label }}@if ($required)<span class="text-pos-danger"> *</span>@endif
    </label>
  @endif
  {{ $slot }}
  @if ($error)
    @error($error)
      <p class="text-xs text-pos-danger" data-test="error-{{ $error }}">{{ $message }}</p>
    @enderror
  @endif
  @if ($hint)
    <p class="text-xs text-pos-muted">{{ $hint }}</p>
  @endif
</div>
