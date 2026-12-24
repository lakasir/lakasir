{{--
  Top-bar button entering / leaving selection mode (SelectsRows), inside <x-slot:actions> of <x-ui.top-bar>.
  <x-ui.selection-toggle :active="$selecting" />   Calls toggleSelecting.
--}}
@props(['active' => false])
<x-ui.icon-button :icon="$active ? 'heroicon-m-x-mark' : 'heroicon-m-check-circle'" :label="$active ? __('Cancel') : __('Select')"
  wire:click="toggleSelecting" {{ $attributes }} />
