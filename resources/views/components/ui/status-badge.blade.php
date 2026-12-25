{{--
  <x-ui.status-badge status="approved" />   <x-ui.status-badge :status="$paid ? 'paid' : 'unpaid'" />
  One colour + icon + label per status (App\Livewire\App\Support\StatusBadge): pending, draft, reviewing, approved,
  rejected, paid, paid_off, unpaid, active, inactive, expired, deleted, open, closed, non_stock. Unknown: gray.
  label: override the text; icon: false hides the icon.
--}}
@props([
    'status',
    'label' => null,
    'icon' => true,
])
@php
  $badge = \App\Livewire\App\Support\StatusBadge::class;
  $iconName = $icon ? $badge::icon($status) : null;
@endphp
<x-ui.badge :color="$badge::color($status)" data-status="{{ $badge::normalize($status) }}" {{ $attributes }}>
  @if ($iconName)
    <x-ui.icon :name="$iconName" class="h-3.5 w-3.5" />
  @endif
  {{ $label ?? $badge::label($status) }}
</x-ui.badge>
