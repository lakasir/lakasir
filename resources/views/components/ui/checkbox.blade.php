{{-- <x-ui.checkbox wire:model="form.permissions" value="read product" label="Read product" /> --}}
@props(['label' => null, 'description' => null])
<label class="flex min-h-11 cursor-pointer items-start gap-3 py-2">
  <input type="checkbox"
    {{ $attributes->class(['mt-0.5 h-5 w-5 shrink-0 border-pos-input-border text-pos-primary focus:ring-pos-primary']) }} />
  <span class="min-w-0 flex-1">
    @if ($label)
      <span class="block text-sm">{{ $label }}</span>
    @endif
    @if ($description)
      <span class="block text-xs text-pos-muted">{{ $description }}</span>
    @endif
    {{ $slot }}
  </span>
</label>
