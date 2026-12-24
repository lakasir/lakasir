{{-- A label / value row for detail screens: <x-ui.detail :label="__('Total')" :value="price_format($s->total_price)" /> (or slot) --}}
@props(['label', 'value' => null])
<div {{ $attributes->class(['flex items-start gap-4 px-4 py-3']) }}>
  <dt class="w-2/5 shrink-0 text-sm text-pos-muted">{{ $label }}</dt>
  <dd class="min-w-0 flex-1 break-words text-right text-sm font-medium">{{ $value ?? $slot }}</dd>
</div>
