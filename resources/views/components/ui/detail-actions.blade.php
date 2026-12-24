{{--
  Detail screens: the action row under the detail card. Primary action first (variant primary), the others
  secondary (outline). Phones: stacked, full width. 840px+: one row, equal widths. Never put Delete here
  (it goes in <x-ui.danger-zone> at the page bottom). Hidden on paper.
  <x-ui.detail-actions>
    <x-ui.button wire:click="openStatusSheet">{{ __('Update status') }}</x-ui.button>
    <x-ui.button variant="secondary" wire:click="togglePaid">{{ __('Set paid') }}</x-ui.button>
  </x-ui.detail-actions>
--}}
<div {{ $attributes->class(['flex flex-col gap-2 pos:flex-row print:hidden [&>*]:w-full pos:[&>*]:w-auto pos:[&>*]:flex-1']) }}
  data-test="detail-actions">{{ $slot }}</div>
