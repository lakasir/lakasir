{{--
  Detail screens: the destructive action, always the last thing on the page, as a red ghost button that opens a
  confirm (ConfirmsDeletion::confirmDelete or a confirm sheet). Without a slot it renders one Delete button and the
  attributes (wire:click, data-test) go on it; with a slot it renders the slot (several destructive buttons).
  <x-ui.danger-zone wire:click="confirmDelete({{ $recordId }}, @js($record->name))" data-test="supplier-delete" />
  <x-ui.danger-zone :label="__('Force delete')" wire:click="confirmForceDelete" />
--}}
@props(['label' => null, 'icon' => 'heroicon-m-trash'])
<div class="border-t border-pos-border pt-4 print:hidden" data-test="danger-zone">
  @if (trim($slot) !== '')
    {{ $slot }}
  @else
    <x-ui.button variant="danger-ghost" block :icon="$icon" {{ $attributes }}>{{ $label ?? __('Delete') }}</x-ui.button>
  @endif
</div>
