@php
  $rows = $this->barcodes;
  $types = ['primary' => __('Primary'), 'secondary' => __('Secondary'), 'internal' => __('Intern'), 'supplier' => __('Suplier')];
@endphp
<div class="space-y-3">
  @if ($canUpdate)
    <x-ui.button variant="secondary" block icon="heroicon-m-qr-code" wire:click="openBarcodeSheet" data-test="barcode-add">
      {{ __('Add barcode') }}
    </x-ui.button>
  @endif
  @if ($rows->isEmpty())
    <x-ui.empty-state icon="heroicon-o-qr-code" :title="__('No barcodes yet')" />
  @else
    <x-ui.list>
      @foreach ($rows->take($tabLimit) as $barcode)
        <x-ui.list-item wire:key="barcode-{{ $barcode->id }}" :title="$barcode->code" :subtitle="$barcode->description ?: '-'"
          icon="heroicon-o-qr-code">
          <x-slot:trailing>
            <span class="flex items-center gap-1">
              <x-ui.badge color="primary">{{ $types[$barcode->type] ?? __('Other') }}</x-ui.badge>
              <x-ui.badge :color="$barcode->is_active ? 'success' : 'gray'">{{ $barcode->is_active ? __('Active') : __('Inactive') }}</x-ui.badge>
            </span>
          </x-slot:trailing>
        </x-ui.list-item>
      @endforeach
    </x-ui.list>
    <x-ui.infinite-scroll :has-more="$rows->count() > $tabLimit" method="loadMoreTab" />
  @endif
</div>
