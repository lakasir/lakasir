{{-- Shift numbers on screen, $summary = PosShift::summary(). --}}
@php
  $posShift = app(\App\Services\MobileApp\Pos\PosShift::class);
  [$color, $verdictText] = match ($posShift->verdict($summary['difference'])) {
      'short' => ['danger', __('Short')],
      'over' => ['primary', __('Over')],
      'balanced' => ['success', __('Balanced')],
      default => ['gray', '-'],
  };
  $who = fn ($user) => $user ? ($user['name'] ?? '#' . $user['id']) : null;
@endphp
<div class="space-y-4" data-test="pos-shift-summary">
  <x-ui.card>
    <div class="text-center" data-test="pos-shift-difference">
      <p class="text-sm text-pos-muted">{{ __('Difference') }}</p>
      <p class="pos-num mt-1 text-3xl font-bold">
        {{ $summary['difference'] === null ? '-' : $posShift->signedMoney((float) $summary['difference']) }}
      </p>
      <x-ui.badge :color="$color" data-test="pos-shift-verdict">{{ $verdictText }}</x-ui.badge>
    </div>
  </x-ui.card>

  <x-ui.card :title="__('Cash in the till')" :padding="false">
    <dl class="divide-y divide-pos-border">
      <x-ui.detail :label="__('Starting cash')"><x-ui.money :amount="(float) $summary['opening_cash']" /></x-ui.detail>
      <x-ui.detail :label="__('Cash sales')"><x-ui.money :amount="(float) $summary['cash_sales']" /></x-ui.detail>
      <x-ui.detail :label="__('Cash in')"><x-ui.money :amount="(float) $summary['cash_in']" /></x-ui.detail>
      <x-ui.detail :label="__('Cash out')">-<x-ui.money :amount="(float) $summary['cash_out']" /></x-ui.detail>
      <x-ui.detail :label="__('Expected cash')"><x-ui.money :amount="(float) $summary['expected_cash']" /></x-ui.detail>
      <x-ui.detail :label="__('Counted cash')" :value="$summary['counted_cash'] === null ? '-' : price_format((float) $summary['counted_cash'])" />
    </dl>
  </x-ui.card>

  <x-ui.card :title="__('Sales')" :padding="false">
    <dl class="divide-y divide-pos-border">
      <x-ui.detail :label="__('Number of sales')" :value="(string) $summary['sales_count']" />
      <x-ui.detail :label="__('Sales total')"><x-ui.money :amount="(float) $summary['sales_total']" /></x-ui.detail>
    </dl>
  </x-ui.card>

  @if (count($summary['non_cash']))
    <x-ui.card :title="__('Non-cash')" :padding="false">
      <p class="px-4 pt-3 text-xs text-pos-muted">{{ __('Not in the till — the provider settles it to your bank account.') }}</p>
      <dl class="divide-y divide-pos-border">
        @foreach ($summary['non_cash'] as $entry)
          <x-ui.detail wire:key="shift-non-cash-{{ $loop->index }}" :label="($entry['name'] ?? __('Other')) . ' (' . $entry['count'] . ')'"
            data-test="pos-shift-non-cash">
            <x-ui.money :amount="(float) $entry['gross']" />
            @if (! empty($entry['fee']))
              <span class="block text-xs text-pos-muted">{{ __('Platform fee') }}: {{ price_format((float) $entry['fee']) }} · {{ __('Net') }}: {{ price_format((float) $entry['net']) }}</span>
            @endif
          </x-ui.detail>
        @endforeach
      </dl>
    </x-ui.card>
  @endif

  <x-ui.card :title="__('Shift')" :padding="false">
    <dl class="divide-y divide-pos-border">
      <x-ui.detail :label="__('Shift')" :value="'#' . $summary['id']" />
      @if ($summary['opened_at'])
        <x-ui.detail :label="__('Opened')" :value="$summary['opened_at']" />
      @endif
      @if ($who($summary['opened_by']))
        <x-ui.detail :label="__('Opened by')" :value="$who($summary['opened_by'])" />
      @endif
      @if ($summary['closed_at'])
        <x-ui.detail :label="__('Closed')" :value="$summary['closed_at']" />
      @endif
      @if ($who($summary['closed_by']))
        <x-ui.detail :label="__('Closed by')" :value="$who($summary['closed_by'])" />
      @endif
    </dl>
  </x-ui.card>
</div>
