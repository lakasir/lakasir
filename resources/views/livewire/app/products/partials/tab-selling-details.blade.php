@php
  $rows = $this->sellingDetails;
  $sellingRoute = \Illuminate\Support\Facades\Route::has('app.sellings.show');
@endphp
<div class="space-y-3">
  @if ($rows->isEmpty())
    <x-ui.empty-state icon="heroicon-o-banknotes" :title="__('Not sold yet')" />
  @else
    <x-ui.list>
      @foreach ($rows->take($tabLimit) as $detail)
        <x-ui.list-item wire:key="detail-{{ $detail->id }}" :title="$detail->selling?->code ?? '#' . $detail->selling_id"
          :subtitle="collect([
              $detail->selling?->date ? \Illuminate\Support\Carbon::parse($detail->selling->date)->translatedFormat('d M Y H:i') : null,
              __('Qty') . ' ' . (float) $detail->qty,
              (float) $detail->discount_price > 0 ? __('Discount') . ' ' . price_format((float) $detail->discount_price) : null,
          ])->filter()->implode(' · ')"
          :meta="price_format((float) $detail->price - (float) $detail->discount_price)"
          :href="$sellingRoute ? route('app.sellings.show', ['record' => $detail->selling_id]) : null">
          @if ($this->showsInitialPrice() && !$locked)
            <x-slot:trailing>
              <span class="text-pos-muted">{{ __('Cost') }}: {{ price_format((float) $detail->cost) }}</span>
            </x-slot:trailing>
          @endif
        </x-ui.list-item>
      @endforeach
    </x-ui.list>
    <x-ui.infinite-scroll :has-more="$rows->count() > $tabLimit" method="loadMoreTab" />
  @endif
</div>
