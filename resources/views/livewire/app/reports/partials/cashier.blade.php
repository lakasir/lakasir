@php
  $footer = $report['footer'];
  $rows = array_values($report['reports']);
@endphp
@include('livewire.app.reports.partials.totals', ['rows' => [
    __('Cost') => $this->initialPriceText($footer['total_cost']),
    __('Selling') => $footer['total_gross'],
    __('Discount per selling') => $footer['total_discount'],
    __('Discount per item') => $footer['total_discount_per_item'],
    __('Net Selling') => $footer['total_net'],
    __('Gross Profit') => $this->initialPriceText($footer['total_gross_profit']),
    __('Net profit before selling discount') => $this->initialPriceText($footer['total_net_profit_before_discount_selling']),
    __('Net profit after selling discount') => $this->initialPriceText($footer['total_net_profit_after_discount_selling']),
    __('Unpaid credit sales (with tax)') => $footer['total_unpaid'],
]])

<section class="space-y-2" data-test="report-rows">
  <x-ui.section-header :title="__('Transactions')" :description="count($rows) . ' ' . __('rows')" />
  @if ($rows === [])
    <x-ui.card><p class="text-center text-sm text-pos-muted">{{ __('No data for this period.') }}</p></x-ui.card>
  @else
    <x-ui.list inset>
      @foreach (array_slice($rows, 0, $limit) as $i => $row)
        <x-ui.list-item wire:key="row-{{ $row['id'] ?? $i }}" :title="$row['number']"
          :subtitle="$row['created_at'] . ' · ' . ($row['user'] ?? '-')"
          :meta="$row['total']['grand_total']">
          <ul class="mt-1 space-y-0.5 text-xs text-pos-muted">
            @foreach ($row['transaction']['items'] as $item)
              <li>{{ $item['product'] }} · {{ $item['product_price'] }} × {{ $item['quantity'] }} = {{ $item['total_after_discount'] }}</li>
            @endforeach
            <li>{{ __('Discount per selling') }}: {{ $row['total']['discount_selling'] }} · {{ __('Net Profit') }}: {{ $this->initialPriceText($row['total']['total_net_profit']) }}</li>
          </ul>
        </x-ui.list-item>
      @endforeach
    </x-ui.list>
    @include('livewire.app.reports.partials.more', ['total' => count($rows)])
  @endif
</section>
