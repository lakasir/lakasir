@php
  $rows = $this->priceUnits;
@endphp
<div class="space-y-3">
  @if ($canUpdate)
    <div class="flex items-center gap-2">
      <x-ui.button variant="secondary" class="flex-1" icon="heroicon-m-plus" wire:click="openPriceUnitSheet" data-test="price-unit-add">
        {{ __('New price unit') }}
      </x-ui.button>
      @if ($rows->isNotEmpty() && $this->canSelectTabRows())
        <x-ui.selection-toggle :active="$selecting" data-test="price-unit-select" />
      @endif
    </div>
  @endif
  @if ($rows->isEmpty())
    <x-ui.empty-state icon="heroicon-o-scale" :title="__('No price units yet')" />
  @else
    <x-ui.list>
      @foreach ($rows->take($tabLimit) as $priceUnit)
        <x-ui.list-item wire:key="price-unit-{{ $priceUnit->id }}" :title="$priceUnit->unit"
          :subtitle="$this->enabled(\App\Features\ProductStock::class) ? __('Stock') . ': ' . (float) $priceUnit->stock : null"
          :meta="price_format((float) $priceUnit->selling_price)"
          :wire:click="$canUpdate ? 'openPriceUnitSheet(' . $priceUnit->id . ')' : null"
          :selectable="$selecting" :selected="$this->isSelected($priceUnit->id)" :value="$priceUnit->id">
          @if ($canUpdate)
            <x-slot:actions>
              <x-ui.icon-button icon="heroicon-m-trash" variant="danger" size="sm" :label="__('Delete')"
                wire:click="confirmDeletePriceUnit({{ $priceUnit->id }})" data-test="price-unit-delete-{{ $priceUnit->id }}" />
            </x-slot:actions>
          @endif
        </x-ui.list-item>
      @endforeach
    </x-ui.list>
    <x-ui.infinite-scroll :has-more="$rows->count() > $tabLimit" method="loadMoreTab" />
  @endif
  @if ($selecting)
    <x-ui.selection-bar class="!px-0" :count="count($selected)" />
  @endif
</div>
