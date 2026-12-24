{{--
  @include('livewire.app.partials.related-sellings', ['title' => __('Sales'), 'test' => 'voucher-sellings', 'withDiscount' => true])
  Used by screens with the ListsRelatedSellings concern.
--}}
@php($summary = $this->sellingSummary)
<x-ui.detail-section :title="$title" data-test="{{ $test }}">
  <div class="grid grid-cols-2 gap-2">
    <x-ui.stat :label="__('Sales count')" :value="number_format($summary['count'])" data-test="{{ $test }}-count" />
    @if ($withDiscount ?? false)
      <x-ui.stat :label="__('Total discount')" :value="price_format($summary['discount'])" data-test="{{ $test }}-discount" />
    @else
      <x-ui.stat :label="__('Total amount')" :value="price_format($summary['total'])" data-test="{{ $test }}-total" />
    @endif
  </div>
  <x-ui.search-bar wire:model.live.debounce.400ms="sellingSearch" :placeholder="__('Search code')" />
  @if ($this->sellingRows->isEmpty())
    <x-ui.empty-state compact icon="heroicon-o-banknotes" :title="__('No transactions yet')" />
  @else
    <x-ui.list inset>
      @foreach ($this->sellingRows->take($sellingLimit) as $selling)
        <x-ui.list-item wire:key="related-selling-{{ $selling->id }}" data-test="related-selling-{{ $selling->id }}"
          :title="$selling->code" :subtitle="$this->sellingSubtitle($selling, $withDiscount ?? false)"
          :meta="price_format((float) $selling->grand_total_price)" :href="$this->sellingUrl($selling->id)">
          <x-slot:trailing>
            <x-ui.status-badge :status="\App\Livewire\App\Support\StatusBadge::paid((bool) $selling->is_paid)" :icon="false" />
          </x-slot:trailing>
        </x-ui.list-item>
      @endforeach
    </x-ui.list>
    <x-ui.infinite-scroll :has-more="$this->sellingRows->count() > $sellingLimit" method="loadMoreSellings" />
  @endif
</x-ui.detail-section>
