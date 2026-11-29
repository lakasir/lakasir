{{-- Payment, success step: the recorded sale. Print / New sale are in the sheet footer (payment/flow). --}}
@php
  $result = $this->paymentResult;
  $isCash = (bool) ($result['is_cash'] ?? false);
  $rows = array_filter([
      $isCash ? [__('Cash received'), 'money', $result['paid'] ?? 0, 'paid'] : null,
      [__('Ref Number'), 'text', $result['code'] ?? '-', 'code'],
      [__('Payment method'), 'text', $result['method'] ?? '-', 'method'],
      ($result['time'] ?? null) ? [__('Payment time'), 'text', $result['time'], 'time'] : null,
      ($result['cashier'] ?? null) ? [__('Cashier'), 'text', $result['cashier'], 'cashier'] : null,
  ]);
@endphp
<div class="flex flex-col items-stretch gap-1 pt-2 text-center" data-test="payment-success">
  <x-filament::icon icon="heroicon-s-check-badge" class="mx-auto h-16 w-16 text-pos-primary" />
  <h2 class="mt-2 text-xl font-bold">{{ __('Payment successful!') }}</h2>
  <p class="mt-2 text-pos-muted">{{ $isCash ? __('Total change') : __('Total payment') }}</p>
  <p class="pos-num text-4xl font-bold" data-test="payment-success-headline"
    x-text="posMoney({{ (float) ($isCash ? ($result['change'] ?? 0) : ($result['total'] ?? 0)) }})"></p>
  @if ($result['is_credit'] ?? false)
    <p class="text-sm text-pos-muted">{{ __('Recorded as a receivable.') }}</p>
  @endif

  <dl class="mt-4 text-left">
    @foreach ($rows as [$label, $type, $value, $key])
      <div class="flex items-start justify-between gap-4 border-b border-pos-input-border py-2.5">
        <dt class="text-pos-muted">{{ $label }}</dt>
        @if ($type === 'money')
          <dd class="pos-num text-right" data-test="payment-success-{{ $key }}" x-text="posMoney({{ (float) $value }})"></dd>
        @else
          <dd class="text-right" data-test="payment-success-{{ $key }}">{{ $value }}</dd>
        @endif
      </div>
    @endforeach
    <div class="flex items-start justify-between gap-4 py-2.5 text-lg font-bold">
      <dt>{{ __('Total payment') }}</dt>
      <dd class="pos-num text-right" data-test="payment-success-total" x-text="posMoney({{ (float) ($result['total'] ?? 0) }})"></dd>
    </div>
  </dl>
</div>
