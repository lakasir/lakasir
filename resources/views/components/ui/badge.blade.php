{{-- <x-ui.badge color="success">Paid</x-ui.badge>   color: primary | success | danger | warning | gray --}}
@props(['color' => 'gray'])
<span
  {{ $attributes->class([
      'inline-flex shrink-0 items-center gap-1 px-2 py-0.5 text-xs font-semibold',
      'bg-pos-primary-soft text-pos-primary' => $color === 'primary',
      'bg-pos-success/10 text-pos-success' => $color === 'success',
      'bg-pos-danger/10 text-pos-danger' => $color === 'danger',
      'bg-pos-warning/10 text-pos-warning' => $color === 'warning',
      'bg-pos-fill text-pos-muted' => $color === 'gray',
  ]) }}>{{ $slot }}</span>
