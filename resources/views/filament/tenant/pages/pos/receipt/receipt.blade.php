{{--
  Receipt body for one sale ($selling with sellingDetails.product, user, paymentMethod, member, table).
  Shared by the history detail (on screen) and the print area (receipt/print). Owner: history area.

  Friend price: what was given away is already inside discount_price (SellingService::calculate()),
  so the total is the custom total; the order note (the friend-price reason) is not printed.
--}}
@php
  use App\Filament\Tenant\Pages\POS;
  use App\Models\Tenants\About;
  use Illuminate\Support\Carbon;

  $about = About::first();
  $shopName = $about?->shop_name ?: config('app.name');
  $tz = POS::historyTimezone();
  $at = $selling->date ? Carbon::parse($selling->date, 'UTC')->setTimezone($tz) : null;
  $subtotal = (float) $selling->sellingDetails->sum('price');
  $itemDiscounts = (float) $selling->total_discount_per_item;
  $discount = (float) $selling->discount_price;
  $taxPrice = (float) $selling->tax_price;
  $method = $selling->paymentMethod;
  $isCash = !$method || $method->type === \App\Models\Tenants\PaymentMethod::TYPE_CASH;
  $qty = fn($v) => rtrim(rtrim(number_format((float) $v, 2, '.', ''), '0'), '.');
  $rate = fn($v) => rtrim(rtrim(number_format((float) $v, 2, '.', ''), '0'), '.');
@endphp
<div class="pos-receipt font-mono text-[12px] leading-snug" data-test="pos-receipt">
  <div class="text-center">
    <p class="text-sm font-bold">{{ $shopName }}</p>
    @if ($about?->shop_location)
      <p class="whitespace-pre-line">{{ $about->shop_location }}</p>
    @endif
    {{-- The printer header, like the footer, lives in the browser (localStorage.printer, set on /member/printer). --}}
    <p class="whitespace-pre-line" x-data="{ header: null }" x-init="(() => { try {
        const p = JSON.parse(localStorage.getItem('printer') || 'null');
        if (p && typeof p.header === 'string' && p.header.trim()) header = p.header.trim();
    } catch (e) {} })()" x-show="header" x-text="header" data-test="pos-receipt-header"></p>
  </div>

  <div class="my-2 border-t border-dashed border-current"></div>

  <dl class="space-y-0.5">
    <div class="flex justify-between gap-2">
      <dt>{{ __('Code') }}</dt>
      <dd class="text-right">{{ $selling->code }}</dd>
    </div>
    @if ($at)
      <div class="flex justify-between gap-2">
        <dt>{{ __('Date') }}</dt>
        <dd class="text-right">{{ $at->format('d M Y H:i') }}</dd>
      </div>
    @endif
    @if ($selling->user)
      <div class="flex justify-between gap-2">
        <dt>{{ __('Cashier') }}</dt>
        <dd class="text-right">{{ $selling->user->name ?: $selling->user->email }}</dd>
      </div>
    @endif
    @if ($selling->table)
      <div class="flex justify-between gap-2">
        <dt>{{ __('Table') }}</dt>
        <dd class="text-right">{{ $selling->table->number }}</dd>
      </div>
    @endif
    @if ($selling->member)
      <div class="flex justify-between gap-2">
        <dt>{{ __('Member') }}</dt>
        <dd class="text-right">{{ $selling->member->name }}</dd>
      </div>
    @endif
  </dl>

  <div class="my-2 border-t border-dashed border-current"></div>

  <ul class="space-y-1.5">
    @foreach ($selling->sellingDetails as $detail)
      <li wire:key="receipt-{{ $selling->id }}-line-{{ $detail->id }}">
        <p class="break-words">{{ $detail->product?->name ?? '#' . $detail->product_id }}</p>
        <div class="flex justify-between gap-2 pl-2">
          <span>{{ $qty($detail->qty) }} × {{ price_format((float) $detail->price / max((float) $detail->qty, 0.0001)) }}</span>
          <span class="text-right">{{ price_format((float) $detail->price) }}</span>
        </div>
        @if ($detail->note)
          <p class="break-words pl-2">* {{ $detail->note }}</p>
        @endif
        @if ((float) $detail->discount_price > 0)
          <div class="flex justify-between gap-2 pl-2">
            <span>{{ __('Discount') }}</span>
            <span class="text-right">-{{ price_format((float) $detail->discount_price) }}</span>
          </div>
        @endif
      </li>
    @endforeach
  </ul>

  <div class="my-2 border-t border-dashed border-current"></div>

  <dl class="space-y-0.5">
    <div class="flex justify-between gap-2">
      <dt>{{ __('Subtotal') }}</dt>
      <dd class="text-right">{{ price_format($subtotal) }}</dd>
    </div>
    @if ($itemDiscounts > 0)
      <div class="flex justify-between gap-2">
        <dt>{{ __('Discount per Item') }}</dt>
        <dd class="text-right">-{{ price_format($itemDiscounts) }}</dd>
      </div>
    @endif
    @if ($discount > 0)
      <div class="flex justify-between gap-2">
        <dt>{{ __('Discount') }}{{ $selling->voucher ? ' (' . __('Voucher') . ' ' . $selling->voucher . ')' : '' }}</dt>
        <dd class="text-right">-{{ price_format($discount) }}</dd>
      </div>
    @endif
    @if ($taxPrice > 0)
      <div class="flex justify-between gap-2">
        <dt>{{ __('Tax') }} ({{ $rate($selling->tax) }}%)</dt>
        <dd class="text-right">{{ price_format($taxPrice) }}</dd>
      </div>
    @endif
    <div class="flex justify-between gap-2 text-sm font-bold">
      <dt>{{ __('Total') }}</dt>
      <dd class="text-right">{{ price_format((float) $selling->grand_total_price) }}</dd>
    </div>
  </dl>

  <div class="my-2 border-t border-dashed border-current"></div>

  <dl class="space-y-0.5">
    <div class="flex justify-between gap-2">
      <dt>{{ __('Paid') }}</dt>
      <dd class="text-right">{{ price_format((float) $selling->payed_money) }}</dd>
    </div>
    @if ($isCash)
      <div class="flex justify-between gap-2">
        <dt>{{ __('Change') }}</dt>
        <dd class="text-right">{{ price_format((float) $selling->money_changes) }}</dd>
      </div>
    @endif
    @if ($method)
      <div class="flex justify-between gap-2">
        <dt>{{ __('Payment method') }}</dt>
        <dd class="text-right">{{ $method->name }}</dd>
      </div>
    @endif
  </dl>

  <div class="my-2 border-t border-dashed border-current"></div>

  {{-- The printer footer lives in the browser (localStorage.printer, set on /member/printer). --}}
  <p class="whitespace-pre-line text-center" x-data="{ footer: null }" x-init="(() => { try {
      const p = JSON.parse(localStorage.getItem('printer') || 'null');
      if (p && typeof p.footer === 'string' && p.footer.trim()) footer = p.footer.trim();
  } catch (e) {} })()" x-text="footer ?? @js(__('Thank you!'))">{{ __('Thank you!') }}</p>
</div>
