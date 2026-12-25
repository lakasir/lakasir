{{--
  Bulk action bar for a list in selection mode (SelectsRows): sticky above the bottom nav.
  <x-ui.selection-bar :count="count($selected)" />
  count: selected rows. The button calls confirmDeleteSelected().
--}}
@props(['count' => 0])
<div {{ $attributes->class(['px-4 pos:px-6']) }} data-test="selection-bar">
  <x-ui.action-bar class="items-center">
    <span class="shrink-0 text-sm text-pos-muted pos:min-w-24">{{ __(':count selected', ['count' => $count]) }}</span>
    <x-ui.button variant="danger" class="flex-1" icon="heroicon-m-trash" wire:click="confirmDeleteSelected" :disabled="$count === 0"
      data-test="delete-selected">
      {{ __('Delete selected') }}
    </x-ui.button>
  </x-ui.action-bar>
</div>
