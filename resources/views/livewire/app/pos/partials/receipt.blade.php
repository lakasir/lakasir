{{--
  Receipt body for one sale ($selling with sellingDetails.product, user, paymentMethod, member, table).
  Same layout as POS v2 receipt/receipt.blade.php. Header and footer come from the printer setting (localStorage.printer).
--}}
@php
  $about = \App\Models\Tenants\About::first();
  $at = app(\App\Services\MobileApp\Pos\PosReceipts::class)->receiptTime($selling);
  $method = $selling->paymentMethod;
  $isCash = !$method || $method->type === \App\Models\Tenants\PaymentMethod::TYPE_CASH;
  $number = fn ($v) => rtrim(rtrim(number_format((float) $v, 2, '.', ''), '0'), '.');
  $pairs = array_filter([
      [__('Code'), $selling->code],
      $at ? [__('Date'), $at->format('d M Y H:i')] : null,
      $selling->user ? [__('Cashier'), $selling->user->name ?: $selling->user->email] : null,
      $selling->table ? [__('Table'), $selling->table->number] : null,
      $selling->member ? [__('Member'), $selling->member->name] : null,
  ]);
@endphp
<div class="font-mono text-[12px] leading-snug" data-test="pos-receipt">
  <div class="text-center">
    <p class="text-sm font-bold">{{ $about?->shop_name ?: config('app.name') }}</p>
    @if ($about?->shop_location)
      <p class="whitespace-pre-line">{{ $about->shop_location }}</p>
    @endif
    <p class="whitespace-pre-line" x-data="{ header: null }" x-init="(() => { try { const p = JSON.parse(localStorage.getItem('printer') || 'null'); if (p && typeof p.header === 'string' && p.header.trim()) header = p.header.trim(); } catch (e) {} })()"
      x-show="header" x-text="header"></p>
  </div>
  <div class="my-2 border-t border-dashed border-current"></div>
  <dl class="space-y-0.5">
    @foreach ($pairs as [$label, $value])
      <div class="flex justify-between gap-2"><dt>{{ $label }}</dt><dd class="text-right">{{ $value }}</dd></div>
    @endforeach
  </dl>
  <div class="my-2 border-t border-dashed border-current"></div>
  <ul class="space-y-1.5">
    @foreach ($selling->sellingDetails as $detail)
      <li wire:key="receipt-{{ $selling->id }}-line-{{ $detail->id }}">
        <p class="break-words">{{ $detail->product?->name ?? '#' . $detail->product_id }}</p>
        <div class="flex justify-between gap-2 pl-2">
          <span>{{ $number($detail->qty) }} × {{ price_format((float) $detail->qty > 0 ? (float) $detail->price / (float) $detail->qty : (float) $detail->price) }}</span>
          <span class="text-right">{{ price_format((float) $detail->price) }}</span>
        </div>
        @if ($detail->note)
          <p class="break-words pl-2">* {{ $detail->note }}</p>
        @endif
        @if ((float) $detail->discount_price > 0)
          <div class="flex justify-between gap-2 pl-2">
            <span>{{ __('Discount') }}</span><span class="text-right">-{{ price_format((float) $detail->discount_price) }}</span>
          </div>
        @endif
      </li>
    @endforeach
  </ul>
  <div class="my-2 border-t border-dashed border-current"></div>
  <dl class="space-y-0.5">
    <div class="flex justify-between gap-2"><dt>{{ __('Subtotal') }}</dt><dd class="text-right">{{ price_format((float) $selling->sellingDetails->sum('price')) }}</dd></div>
    @if ((float) $selling->total_discount_per_item > 0)
      <div class="flex justify-between gap-2"><dt>{{ __('Discount per Item') }}</dt><dd class="text-right">-{{ price_format((float) $selling->total_discount_per_item) }}</dd></div>
    @endif
    @if ((float) $selling->discount_price > 0)
      <div class="flex justify-between gap-2">
        <dt>{{ __('Discount') }}{{ $selling->voucher ? ' (' . __('Voucher') . ' ' . $selling->voucher . ')' : '' }}</dt>
        <dd class="text-right">-{{ price_format((float) $selling->discount_price) }}</dd>
      </div>
    @endif
    @if ((float) $selling->tax_price > 0)
      <div class="flex justify-between gap-2"><dt>{{ __('Tax') }} ({{ $number($selling->tax) }}%)</dt><dd class="text-right">{{ price_format((float) $selling->tax_price) }}</dd></div>
    @endif
    <div class="flex justify-between gap-2 text-sm font-bold"><dt>{{ __('Total') }}</dt><dd class="text-right">{{ price_format((float) $selling->grand_total_price) }}</dd></div>
  </dl>
  <div class="my-2 border-t border-dashed border-current"></div>
  <dl class="space-y-0.5">
    <div class="flex justify-between gap-2"><dt>{{ __('Paid') }}</dt><dd class="text-right">{{ price_format((float) $selling->payed_money) }}</dd></div>
    @if ($isCash)
      <div class="flex justify-between gap-2"><dt>{{ __('Change') }}</dt><dd class="text-right">{{ price_format((float) $selling->money_changes) }}</dd></div>
    @endif
    @if ($method)
      <div class="flex justify-between gap-2"><dt>{{ __('Payment method') }}</dt><dd class="text-right">{{ $method->name }}</dd></div>
    @endif
  </dl>
  <div class="my-2 border-t border-dashed border-current"></div>
  <p class="whitespace-pre-line text-center" x-data="{ footer: null }" x-init="(() => { try { const p = JSON.parse(localStorage.getItem('printer') || 'null'); if (p && typeof p.footer === 'string' && p.footer.trim()) footer = p.footer.trim(); } catch (e) {} })()"
    x-text="footer ?? @js(__('Thank you!'))">{{ __('Thank you!') }}</p>
</div>
