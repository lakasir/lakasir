{{-- End-of-shift numbers, $summary = ManagesShift::shiftSummaryFor(). Owner: shift area. --}}
@php
  $verdict = $this->shiftVerdict($summary['difference']);
  [$tone, $verdictText] = match ($verdict) {
      'short' => ['bg-[color-mix(in_srgb,var(--pos-danger)_12%,transparent)] text-pos-danger', __('Short')],
      'over' => ['bg-pos-primary-soft text-pos-primary', __('Over')],
      'balanced' => ['bg-[color-mix(in_srgb,var(--pos-success)_12%,transparent)] text-pos-success', __('Balanced')],
      default => ['bg-pos-fill text-pos-muted', '-'],
  };
  $row = 'flex items-baseline justify-between gap-4 border-b border-pos-border py-2.5 text-sm';
  $heading = 'mt-5 mb-1 text-base font-bold';
@endphp
<div data-test="pos-shift-summary">
  <div class="px-5 py-4 text-center {{ $tone }}" data-test="pos-shift-difference">
    <p class="text-sm">{{ __('Difference') }}</p>
    <p class="mt-1 text-3xl font-bold pos-num">
      {{ $summary['difference'] === null ? '-' : $this->shiftSignedMoney($summary['difference']) }}
    </p>
    <p class="text-sm" data-test="pos-shift-verdict">{{ $verdictText }}</p>
  </div>

  <div class="mt-2">
    <div class="{{ $row }}"><span class="text-pos-muted">{{ __('Expected cash') }}</span>
      <span class="pos-num">{{ price_format($summary['expected_cash']) }}</span></div>
    <div class="{{ $row }}"><span class="text-pos-muted">{{ __('Counted cash') }}</span>
      <span class="pos-num">{{ $summary['counted_cash'] === null ? '-' : price_format($summary['counted_cash']) }}</span></div>
    <div class="{{ $row }}"><span class="text-pos-muted">{{ __('Starting cash') }}</span>
      <span class="pos-num">{{ price_format($summary['opening_cash']) }}</span></div>
    <div class="{{ $row }} border-b-0"><span class="text-pos-muted">{{ __('Cash sales') }}</span>
      <span class="pos-num">{{ price_format($summary['cash_sales']) }}</span></div>
  </div>

  <h4 class="{{ $heading }}">{{ __('Sales') }}</h4>
  <div class="{{ $row }}"><span class="text-pos-muted">{{ __('Number of sales') }}</span>
    <span class="pos-num">{{ $summary['sales_count'] }}</span></div>
  <div class="{{ $row }} border-b-0 font-semibold"><span>{{ __('Sales total') }}</span>
    <span class="pos-num">{{ price_format($summary['sales_total']) }}</span></div>

  @if (count($summary['payment_methods']))
    <h4 class="{{ $heading }}">{{ __('By payment method') }}</h4>
    @foreach ($summary['payment_methods'] as $method)
      <div class="{{ $row }} {{ $loop->last ? 'border-b-0' : '' }}"
        wire:key="pos-shift-method-{{ $method['payment_method_id'] ?? 'none' }}">
        <span class="text-pos-muted">{{ $method['name'] ?? __('Other') }} ({{ $method['count'] }})</span>
        <span class="pos-num">{{ price_format($method['total']) }}</span>
      </div>
    @endforeach
  @endif

  @if (count($summary['channels']))
    <h4 class="{{ $heading }}">{{ __('By channel') }}</h4>
    @foreach ($summary['channels'] as $channel)
      <div class="{{ $row }} {{ $loop->last ? 'border-b-0' : '' }}"
        wire:key="pos-shift-channel-{{ $channel['channel'] }}" data-test="pos-shift-channel-{{ $channel['channel'] }}">
        <span class="text-pos-muted">{{ $channel['name'] }} ({{ $channel['count'] }})</span>
        <span class="pos-num">{{ price_format($channel['total']) }}</span>
      </div>
      <p class="pb-2 text-xs text-pos-muted">{{ __('Platform fee') }}: {{ price_format($channel['fee']) }}</p>
    @endforeach
  @endif

  <h4 class="{{ $heading }}">{{ __('Shift') }}</h4>
  @if ($summary['opened_at'])
    <div class="{{ $row }}"><span class="text-pos-muted">{{ __('Opened') }}</span><span>{{ $summary['opened_at'] }}</span></div>
  @endif
  @if ($summary['opened_by'])
    <div class="{{ $row }}"><span class="text-pos-muted">{{ __('Opened by') }}</span>
      <span>{{ $summary['opened_by']['name'] ?? '#' . $summary['opened_by']['id'] }}</span></div>
  @endif
  @if ($summary['closed_at'])
    <div class="{{ $row }}"><span class="text-pos-muted">{{ __('Closed') }}</span><span>{{ $summary['closed_at'] }}</span></div>
  @endif
  @if ($summary['closed_by'])
    <div class="{{ $row }} border-b-0"><span class="text-pos-muted">{{ __('Closed by') }}</span>
      <span>{{ $summary['closed_by']['name'] ?? '#' . $summary['closed_by']['id'] }}</span></div>
  @endif
</div>
