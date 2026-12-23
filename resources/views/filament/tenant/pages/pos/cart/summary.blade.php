{{--
  Order rows (member, table, discount, voucher, custom total, note) and the totals summary.
  Shared by the tablet pane and the phone cart screen. Expects: $totals, $issues.
  Every amount is from $totals (SellingService::calculate()).
--}}
@php
  $order = $this->order;
  $voucherCode = (string) ($order['voucher'] ?? '');
  $friend = (bool) ($totals['friend_price'] ?? false);
  $discountOn = feature(\App\Features\Discount::class);
  $memberOn = hasFeatureAndPermission(\App\Features\Member::class, 'read member');
  $voucherOn = hasFeatureAndPermission(\App\Features\Voucher::class);
  $friendOn = can('use friend price');
  $tables = $this->orderTables;
  $tableNumber = $order['table_id'] ? $tables->firstWhere('id', $order['table_id'])?->number : null;
  $member = $memberOn ? $this->orderMember : null;
  $channel = $this->channel;
  $delivery = $channel->isDelivery();
  $fee = (float) ($totals['fee'] ?? 0);
  $feePercent = (float) ($totals['fee_percent'] ?? 0);
  // The friend price adds its difference to discount_price; the order discount is what was there before it.
  $orderDiscount = (float) $totals['discount_price'] - ($friend ? (float) $totals['normal_amount_due'] - (float) $totals['amount_due'] : 0);
  $rowClass = 'flex w-full items-center gap-3 py-2.5 text-left text-sm hover:bg-pos-fill -mx-1 px-1';
@endphp

{{-- Order rows --}}
<div class="divide-y divide-pos-border border-y border-pos-border" data-test="pos-order-rows">
  @if ($memberOn)
    <button type="button" class="{{ $rowClass }}" @click="sheet = 'member'" data-test="pos-row-member">
      <x-filament::icon icon="heroicon-m-user" class="h-5 w-5 text-pos-muted" />
      <span class="flex-1 text-pos-muted">{{ __('Member') }}</span>
      <span class="truncate {{ $member ? 'font-medium' : 'text-pos-primary' }}">{{ $member?->name ?? __('No member') }}</span>
      <x-filament::icon icon="heroicon-m-chevron-right" class="h-4 w-4 text-pos-muted" />
    </button>
  @endif

  @if ($tables->isNotEmpty())
    <button type="button" class="{{ $rowClass }}" @click="sheet = 'table'" data-test="pos-row-table">
      <x-filament::icon icon="heroicon-m-squares-2x2" class="h-5 w-5 text-pos-muted" />
      <span class="flex-1 text-pos-muted">{{ __('Table') }}</span>
      <span class="truncate {{ $tableNumber ? 'font-medium' : 'text-pos-primary' }}">{{ $tableNumber ?? __('No table') }}</span>
      <x-filament::icon icon="heroicon-m-chevron-right" class="h-4 w-4 text-pos-muted" />
    </button>
  @endif

  @if ($discountOn)
    <div>
      <button type="button" class="{{ $rowClass }}" @click="sheet = 'order-discount'" data-test="pos-row-discount">
        <x-filament::icon icon="heroicon-m-receipt-percent" class="h-5 w-5 text-pos-muted" />
        <span class="flex-1 text-pos-muted">{{ __('Discount') }}</span>
        <span class="pos-num {{ ! $voucherCode && (float) $order['discount_price'] > 0 ? 'font-medium' : 'text-pos-primary' }}">
          {{ ! $voucherCode && (float) $order['discount_price'] > 0 ? '-' . price_format($this->money($order['discount_price'])) : __('Add discount') }}
        </span>
        <x-filament::icon icon="heroicon-m-chevron-right" class="h-4 w-4 text-pos-muted" />
      </button>
      @isset($issues['discount_price'])
        <p class="pb-2 text-xs text-pos-danger" data-test="pos-issue-discount">{{ $issues['discount_price'] }}</p>
      @endisset
    </div>
  @endif

  @if ($voucherOn)
    <div>
      <button type="button" class="{{ $rowClass }}" @click="sheet = 'voucher'" data-test="pos-row-voucher">
        <x-filament::icon icon="heroicon-m-ticket" class="h-5 w-5 text-pos-muted" />
        <span class="flex-1 text-pos-muted">{{ $voucherCode ? __('Voucher') . ' (' . $voucherCode . ')' : __('Voucher') }}</span>
        @if (! $voucherCode)
          <span class="text-pos-primary">{{ __('Add voucher') }}</span>
        @elseif (isset($issues['voucher']))
          <span class="text-pos-danger">{{ __('Not applied') }}</span>
        @else
          <span class="font-medium pos-num">-{{ price_format($orderDiscount) }}</span>
        @endif
        <x-filament::icon icon="heroicon-m-chevron-right" class="h-4 w-4 text-pos-muted" />
      </button>
      @isset($issues['voucher'])
        <p class="pb-2 text-xs text-pos-danger" data-test="pos-issue-voucher">{{ $issues['voucher'] }}</p>
      @endisset
    </div>
  @endif

  @if ($friendOn || $friend)
    <div>
      <button type="button" class="{{ $rowClass }}" @click="sheet = 'custom-total'" data-test="pos-row-custom-total">
        <x-filament::icon icon="heroicon-m-hand-raised" class="h-5 w-5 text-pos-muted" />
        <span class="flex-1 text-pos-muted">{{ __('Custom total') }}</span>
        <span class="truncate {{ $friend ? 'font-medium pos-num' : 'text-pos-primary' }}">
          {{ $friend ? price_format($this->money($order['custom_total'])) : __('Set') }}
        </span>
        <x-filament::icon icon="heroicon-m-chevron-right" class="h-4 w-4 text-pos-muted" />
      </button>
      @isset($issues['custom_total'])
        <p class="pb-2 text-xs text-pos-danger" data-test="pos-issue-custom-total">{{ $issues['custom_total'] }}</p>
      @endisset
    </div>
  @endif

  <div>
    <div class="flex w-full items-center gap-3 py-2.5 text-sm -mx-1 px-1" data-test="pos-row-channel">
      <x-filament::icon icon="heroicon-m-truck" class="h-5 w-5 text-pos-muted" />
      <span class="flex-1 text-pos-muted">{{ __('Sales channel') }}</span>
      <span class="truncate font-medium">{{ $channel->label() }}</span>
    </div>
    @if ($delivery)
      <div class="flex w-full items-center gap-3 py-2.5 text-sm -mx-1 px-1" data-test="pos-row-fee">
        <x-filament::icon icon="heroicon-m-scissors" class="h-5 w-5 text-pos-muted" />
        <span class="flex-1 text-pos-muted">{{ __('Platform fee') }}</span>
        @if ($feePercent > 0 || $fee > 0)
          <span class="pos-num font-medium">
            {{ rtrim(rtrim(number_format($feePercent, 2, '.', ''), '0'), '.') }}% · -{{ price_format($fee) }}
          </span>
        @elseif (can('access channel setting'))
          <a href="{{ \App\Filament\Tenant\Pages\ChannelSetting::getUrl() }}"
            class="text-pos-primary underline">{{ __('Not set') }}</a>
        @else
          <span class="text-pos-muted">{{ __('Not set') }}</span>
        @endif
      </div>
    @endif
  </div>

  <button type="button" class="{{ $rowClass }}" @click="sheet = 'order-note'" data-test="pos-row-note">
    <x-filament::icon icon="heroicon-m-pencil-square" class="h-5 w-5 text-pos-muted" />
    <span class="shrink-0 text-pos-muted">{{ __('Order note') }}</span>
    <span class="min-w-0 flex-1 truncate text-right {{ $order['note'] ? '' : 'text-pos-primary' }}">
      {{ $order['note'] ?: __('Add note') }}
    </span>
    <x-filament::icon icon="heroicon-m-chevron-right" class="h-4 w-4 text-pos-muted" />
  </button>
</div>

{{-- Summary --}}
<dl class="mt-3 space-y-1.5 text-sm" data-test="pos-summary">
  <div class="flex justify-between gap-3">
    <dt class="text-pos-muted">{{ __('Subtotal') }}</dt>
    <dd class="pos-num" data-test="pos-summary-subtotal">{{ price_format((float) $totals['subtotal']) }}</dd>
  </div>
  @if ((float) $totals['total_discount_per_item'] > 0)
    <div class="flex justify-between gap-3">
      <dt class="text-pos-muted">{{ __('Item discounts') }}</dt>
      <dd class="pos-num">-{{ price_format((float) $totals['total_discount_per_item']) }}</dd>
    </div>
  @endif
  @if ($orderDiscount > 0)
    <div class="flex justify-between gap-3">
      <dt class="text-pos-muted">
        {{ $totals['voucher_applied'] ? __('Voucher') . ' ' . $voucherCode : __('Discount') }}
      </dt>
      <dd class="pos-num" data-test="pos-summary-discount">-{{ price_format($orderDiscount) }}</dd>
    </div>
  @endif
  @if (feature(\App\Features\SellingTax::class) && (float) $totals['tax_price'] > 0)
    <div class="flex justify-between gap-3">
      <dt class="text-pos-muted">{{ __('Tax') }} {{ rtrim(rtrim(number_format((float) $totals['tax'], 2, '.', ''), '0'), '.') }}%</dt>
      <dd class="pos-num">{{ price_format((float) $totals['tax_price']) }}</dd>
    </div>
  @endif
  @if ($friend)
    <div class="flex justify-between gap-3">
      <dt class="min-w-0 text-pos-muted">
        {{ __('Friend price') }}
        @if ($order['friend_reason'])
          <span class="block truncate text-xs">{{ $order['friend_reason'] }}</span>
        @endif
      </dt>
      <dd class="text-right pos-num">
        <span class="block text-xs text-pos-muted line-through">{{ price_format((float) $totals['normal_amount_due']) }}</span>
        {{ price_format((float) $totals['amount_due']) }}
      </dd>
    </div>
  @endif
  <div class="flex items-baseline justify-between gap-3 border-t border-pos-border pt-2">
    <dt class="text-base font-semibold">{{ __('Total') }}</dt>
    <dd class="text-xl font-bold pos-num" data-test="pos-summary-total">{{ price_format((float) $totals['amount_due']) }}</dd>
  </div>
  @if ($delivery && $fee > 0)
    <div class="flex justify-between gap-3">
      <dt class="text-pos-muted">{{ __('Net received') }}</dt>
      <dd class="pos-num font-semibold" data-test="pos-summary-net">
        {{ price_format((float) $totals['amount_due'] - $fee) }}
      </dd>
    </div>
  @endif
</dl>
