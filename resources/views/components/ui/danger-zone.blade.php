{{--
  Detail screens: the destructive action, always the last thing on the page, as a red ghost button that opens a
  confirm (ConfirmsDeletion::confirmDelete or a confirm sheet). The attributes (wire:click, data-test) go on the button.
  <x-ui.danger-zone wire:click="confirmDelete({{ $recordId }}, @js($record->name))" data-test="supplier-delete" />
  <x-ui.danger-zone :label="__('Force delete')" wire:click="confirmForceDelete" />
--}}
@props(['label' => null])
<div class="border-t border-pos-border pt-4 print:hidden" data-test="danger-zone">
  <x-ui.button variant="danger-ghost" block icon="heroicon-m-trash" {{ $attributes }}>{{ $label ?? __('Delete') }}</x-ui.button>
</div>
