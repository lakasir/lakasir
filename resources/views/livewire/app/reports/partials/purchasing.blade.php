@php
  $footer = $report['footer'];
  $rows = array_values($report['reports']);
@endphp
@include('livewire.app.reports.partials.totals', ['rows' => [
    __('Total initial price') => $this->initialPriceText($footer['grand_total_initial_price']),
    __('Total selling price') => $footer['grand_total_selling_price'],
]])

<section class="space-y-2" data-test="report-rows">
  <x-ui.section-header :title="__('Purchasing')" :description="count($rows) . ' ' . __('rows')" />
  @if ($rows === [])
    <x-ui.card><p class="text-center text-sm text-pos-muted">{{ __('No data for this period.') }}</p></x-ui.card>
  @else
    <x-ui.list inset>
      @foreach (array_slice($rows, 0, $limit) as $i => $row)
        <x-ui.list-item wire:key="row-{{ $i }}" :title="$row['supplier']" :subtitle="$row['date']"
          :meta="$this->initialPriceText($row['subtotal_total_initial_price'])">
          <ul class="mt-1 space-y-0.5 text-xs text-pos-muted">
            @foreach ($row['stocks'] ?? [] as $stock)
              <li>{{ $stock['product_name'] }} · {{ $stock['init_stock'] }} {{ $stock['product_unit'] }} × {{ $this->initialPriceText($stock['initial_price']) }} = {{ $this->initialPriceText($stock['total_initial_price']) }} ({{ __('Selling price') }} {{ $stock['total_selling_price'] }})</li>
            @endforeach
          </ul>
        </x-ui.list-item>
      @endforeach
    </x-ui.list>
    @include('livewire.app.reports.partials.more', ['total' => count($rows)])
  @endif
</section>
