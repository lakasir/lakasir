@php
  $footer = $report['footer'];
  $rows = array_values($report['reports']);
@endphp
@include('livewire.app.reports.partials.totals', ['rows' => [
    __('Qty') => $footer['total_qty'],
    __('Cost') => $this->initialPriceText($footer['total_cost']),
    __('Selling') => $footer['total_gross'],
    __('Discount per selling') => $footer['total_discount'],
    __('Discount per item') => $footer['total_all_discount_per_item'],
    __('Net Selling') => $footer['total_net'],
    __('Gross Profit') => $this->initialPriceText($footer['total_gross_profit']),
    __('Net profit before selling discount') => $this->initialPriceText($footer['total_net_profit_before_discount_selling']),
    __('Net profit after selling discount') => $this->initialPriceText($footer['total_net_profit_after_discount_selling']),
]])

<section class="space-y-2" data-test="report-rows">
  <x-ui.section-header :title="__('Products')" :description="count($rows) . ' ' . __('rows')" />
  @if ($rows === [])
    <x-ui.card><p class="text-center text-sm text-pos-muted">{{ __('No data for this period.') }}</p></x-ui.card>
  @else
    <x-ui.list inset>
      @foreach (array_slice($rows, 0, $limit) as $i => $row)
        <x-ui.list-item wire:key="row-{{ $i }}" :title="$row['name']"
          :subtitle="($row['sku'] ?? '-') . ' · ' . $row['selling_price'] . ' × ' . $row['qty']"
          :meta="$row['total_after_discount']">
          <x-slot:trailing>
            <span class="text-xs text-pos-muted">{{ __('Net Profit') }} {{ $this->initialPriceText($row['net_profit']) }}</span>
          </x-slot:trailing>
          <p class="mt-1 text-xs text-pos-muted">{{ __('Cost') }}: {{ $this->initialPriceText($row['cost']) }} · {{ __('Discount') }}: {{ $row['discount_price'] }} · {{ __('Gross Profit') }}: {{ $this->initialPriceText($row['gross_profit']) }}</p>
        </x-ui.list-item>
      @endforeach
    </x-ui.list>
    @include('livewire.app.reports.partials.more', ['total' => count($rows)])
  @endif
</section>
