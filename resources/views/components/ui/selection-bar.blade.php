{{--
  Bulk action bar for a list in selection mode (SelectsRows): sticky above the bottom nav.
  <x-ui.selection-bar :count="count($selected)" />
  Props: count (selected rows), action (Livewire method, default confirmDeleteSelected), label (default "Delete selected"),
  icon (default trash), variant (default danger). Default slot: extra buttons before the main one.
--}}
@props([
    'count' => 0,
    'action' => 'confirmDeleteSelected',
    'label' => null,
    'icon' => 'heroicon-m-trash',
    'variant' => 'danger',
])
<div {{ $attributes->class(['px-4 pos:px-6']) }} data-test="selection-bar">
  <x-ui.action-bar class="items-center">
    <span class="shrink-0 text-sm text-pos-muted pos:min-w-24">{{ __(':count selected', ['count' => $count]) }}</span>
    {{ $slot }}
    <x-ui.button :variant="$variant" class="flex-1" :icon="$icon" wire:click="{{ $action }}" :disabled="$count === 0"
      data-test="delete-selected">
      {{ $label ?? __('Delete selected') }}
    </x-ui.button>
  </x-ui.action-bar>
</div>
