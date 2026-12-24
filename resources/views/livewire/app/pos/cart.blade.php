{{--
  Cart (app.pos.cart). Every amount is PosCart::totals() (SellingService::calculate()). Sheets: line, member,
  table, discount, voucher, custom-total, note, clear-cart.
  $pane: rendered in the app.pos right pane (Pos\Pane) with an inline header, Pay opens the payment modal; the full
  page sends 840px+ to app.pos (hidden meanwhile, no flash).
--}}
@php
  $cart = $this->cart;
  $lines = $cart->lines();
  $totals = $cart->totals();
  $issues = $cart->issues();
  $order = $cart->order();
  $member = \App\Services\MobileApp\Pos\PosCart::membersEnabled() ? $cart->member() : null;
  $tables = $cart->tables();
  $table = $order['table_id'] ? $tables->firstWhere('id', $order['table_id']) : null;
  $voucherCode = (string) ($order['voucher'] ?? '');
  $friend = (bool) ($totals['friend_price'] ?? false);
  $channel = $cart->channel();
  $fee = (float) ($totals['fee'] ?? 0);
  $feePercent = (float) ($totals['fee_percent'] ?? 0);
  $orderDiscount = (float) $totals['discount_price'] - ($friend ? (float) $totals['normal_amount_due'] - (float) $totals['amount_due'] : 0);
  $rate = fn ($v) => rtrim(rtrim(number_format((float) $v, 2, '.', ''), '0'), '.');
  $editing = $this->editingLine;
@endphp
<div data-test="pos-cart" @class(['flex h-full min-h-0 flex-col' => $pane, 'pos:invisible' => !$pane])
  @unless ($pane) x-data x-init="const wideCashier = () => wide && Livewire.navigate(@js(route('app.pos'))); wideCashier(); $watch('wide', wideCashier)" @endunless>
  <x-ui.top-bar :title="$pane ? __('Cart') . ($lines->isNotEmpty() ? ' (' . $this->qty($cart->count()) . ')' : '') : __('Cart')"
    :back="$pane ? null : route('app.pos')" :inline="$pane">
    @if ($lines->isNotEmpty())
      <x-slot:actions>
        <x-ui.icon-button icon="heroicon-m-trash" variant="danger" :label="__('Clear cart')" @click="sheet = 'clear-cart'"
          data-test="pos-clear-cart" />
      </x-slot:actions>
    @endif
  </x-ui.top-bar>

  @if ($lines->isEmpty())
    <x-ui.page :class="$pane ? 'flex flex-1 flex-col justify-center' : ''">
      <x-ui.empty-state icon="heroicon-o-shopping-cart" :title="__('The cart is empty')"
        :description="$pane ? __('Tap a product to add it.') : null">
        @unless ($pane)
          <x-ui.button :href="route('app.pos')">{{ __('Add products') }}</x-ui.button>
        @endunless
      </x-ui.empty-state>
    </x-ui.page>
  @else
    <div @class(['min-h-0 flex-1 overflow-y-auto' => $pane]) data-test="pos-cart-body">
      <x-ui.page>
        <x-ui.card :padding="false">
          <x-ui.list>
            @foreach ($lines as $line)
              @php
                $calculated = collect($totals['products'])->values()->get($loop->index);
                $linePrice = (float) ($calculated['price'] ?? $line->price);
              @endphp
              <x-ui.list-item wire:key="pos-line-{{ $line->id }}" data-test="pos-line-{{ $line->id }}"
                :title="$line->product?->name ?? '#' . $line->product_id"
                :subtitle="$this->qty($line->qty) . ' × ' . ($line->priceUnit ? $line->priceUnit->unit . ' · ' : '') . price_format($linePrice / max((float) $line->qty, 0.0001))"
                :meta="price_format($linePrice)" :image="$line->hero_image" wire:click="editLine({{ $line->id }})">
                @if ((float) $line->discount_price > 0)
                  <span class="block text-xs text-pos-success">{{ __('Discount') }} -{{ price_format((float) $line->discount_price) }}</span>
                @endif
                @if ($line->note)
                  <span class="block truncate text-xs text-pos-muted">* {{ $line->note }}</span>
                @endif
                @isset($issues['lines.' . $line->id])
                  <span class="block text-xs text-pos-danger">{{ $issues['lines.' . $line->id] }}</span>
                @endisset
              </x-ui.list-item>
              <li class="flex items-center justify-end gap-2 px-4 pb-3" wire:key="pos-line-qty-{{ $line->id }}">
                <x-ui.icon-button icon="heroicon-m-minus" variant="secondary" size="sm" :label="__('Decrease')"
                  wire:click="decrement({{ $line->id }})" data-test="pos-line-dec-{{ $line->id }}" />
                <span class="pos-num w-10 text-center text-sm font-semibold">{{ $this->qty($line->qty) }}</span>
                <x-ui.icon-button icon="heroicon-m-plus" variant="secondary" size="sm" :label="__('Increase')"
                  wire:click="increment({{ $line->id }})" data-test="pos-line-inc-{{ $line->id }}" />
              </li>
            @endforeach
          </x-ui.list>
        </x-ui.card>

        <x-ui.card :padding="false">
          <x-ui.list>
            @if (\App\Services\MobileApp\Pos\PosCart::membersEnabled())
              <x-ui.list-item icon="heroicon-o-user" :title="__('Member')" :subtitle="$member?->name ?? __('No member')"
                @click="sheet = 'member'" chevron data-test="pos-row-member" />
            @endif
            @if ($tables->isNotEmpty())
              <x-ui.list-item icon="heroicon-o-squares-2x2" :title="__('Table')" :subtitle="$table?->number ?? __('No table')"
                @click="sheet = 'table'" chevron data-test="pos-row-table" />
            @endif
            @if ($this->discountEnabled())
              <x-ui.list-item icon="heroicon-o-receipt-percent" :title="__('Discount')"
                :subtitle="!$voucherCode && (float) $order['discount_price'] > 0 ? '-' . price_format((float) $order['discount_price']) : __('Add discount')"
                wire:click="openDiscount" chevron data-test="pos-row-discount">
                @isset($issues['discount_price'])
                  <span class="block text-xs text-pos-danger" data-test="pos-issue-discount">{{ $issues['discount_price'] }}</span>
                @endisset
              </x-ui.list-item>
            @endif
            @if ($this->voucherEnabled())
              <x-ui.list-item icon="heroicon-o-ticket" :title="$voucherCode ? __('Voucher') . ' (' . $voucherCode . ')' : __('Voucher')"
                :subtitle="!$voucherCode ? __('Add voucher') : (isset($issues['voucher']) ? __('Not applied') : '-' . price_format($orderDiscount))"
                wire:click="openVoucher" chevron data-test="pos-row-voucher">
                @isset($issues['voucher'])
                  <span class="block text-xs text-pos-danger" data-test="pos-issue-voucher">{{ $issues['voucher'] }}</span>
                @endisset
              </x-ui.list-item>
            @endif
            @if ($this->allows('use friend price') || $friend)
              <x-ui.list-item icon="heroicon-o-hand-raised" :title="__('Custom total')"
                :subtitle="$friend ? price_format((float) $order['custom_total']) : __('Set')" wire:click="openCustomTotal" chevron
                data-test="pos-row-custom-total">
                @isset($issues['custom_total'])
                  <span class="block text-xs text-pos-danger" data-test="pos-issue-custom-total">{{ $issues['custom_total'] }}</span>
                @endisset
              </x-ui.list-item>
            @endif
            <x-ui.list-item icon="heroicon-o-truck" :title="__('Sales channel')" :subtitle="$channel->label()"
              data-test="pos-row-channel">
              @if ($channel->isDelivery())
                <span class="block text-xs text-pos-muted">
                  {{ __('Platform fee') }}:
                  {{ $feePercent > 0 || $fee > 0 ? $rate($feePercent) . '% · -' . price_format($fee) : __('Not set') }}
                </span>
              @endif
            </x-ui.list-item>
            <x-ui.list-item icon="heroicon-o-pencil-square" :title="__('Order note')" :subtitle="$order['note'] ?: __('Add note')"
              wire:click="openNote" chevron data-test="pos-row-note" />
          </x-ui.list>
        </x-ui.card>

        <x-ui.card>
          <dl class="space-y-1.5 text-sm" data-test="pos-summary">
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
                <dt class="text-pos-muted">{{ $totals['voucher_applied'] ? __('Voucher') . ' ' . $voucherCode : __('Discount') }}</dt>
                <dd class="pos-num" data-test="pos-summary-discount">-{{ price_format($orderDiscount) }}</dd>
              </div>
            @endif
            @if ($this->taxEnabled() && (float) $totals['tax_price'] > 0)
              <div class="flex justify-between gap-3">
                <dt class="text-pos-muted">{{ __('Tax') }} {{ $rate($totals['tax']) }}%</dt>
                <dd class="pos-num" data-test="pos-summary-tax">{{ price_format((float) $totals['tax_price']) }}</dd>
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
                <dd class="pos-num text-right">
                  <span class="block text-xs text-pos-muted line-through">{{ price_format((float) $totals['normal_amount_due']) }}</span>
                  {{ price_format((float) $totals['amount_due']) }}
                </dd>
              </div>
            @endif
            <div class="flex items-baseline justify-between gap-3 border-t border-pos-border pt-2">
              <dt class="text-base font-semibold">{{ __('Total') }}</dt>
              <dd class="pos-num text-xl font-bold" data-test="pos-summary-total">{{ price_format((float) $totals['amount_due']) }}</dd>
            </div>
            @if ($channel->isDelivery() && $fee > 0)
              <div class="flex justify-between gap-3">
                <dt class="text-pos-muted">{{ __('Net received') }}</dt>
                <dd class="pos-num font-semibold">{{ price_format((float) $totals['amount_due'] - $fee) }}</dd>
              </div>
            @endif
          </dl>
        </x-ui.card>
      </x-ui.page>
    </div>

    <x-ui.action-bar :docked="$pane">
      <x-ui.button block size="lg" wire:click="checkout" loading data-test="pos-pay">
        {{ __('Pay') }} · <span class="pos-num">{{ price_format((float) $totals['amount_due']) }}</span>
      </x-ui.button>
    </x-ui.action-bar>
  @endif

  <x-ui.sheet name="line" :title="$editing?->product?->name ?? __('Edit item')">
    @if ($editing)
      @php
        $product = $editing->product;
        $unitOptions = ['' => ($product->unit ?: __('Base unit')) . ' · ' . price_format((float) $product->selling_price)]
            + $product->priceUnits->mapWithKeys(fn ($unit) => [$unit->id => $unit->unit . ' · ' . price_format((float) $unit->selling_price)])->all();
      @endphp
      <div class="space-y-4" data-test="pos-line-sheet">
        <x-ui.stepper keypad wire:model="line.qty" :min="0" :label="__('Quantity')" />
        @if ($product->priceUnits->isNotEmpty())
          <x-ui.select wire:model="line.price_unit_id" :label="__('Other price')" :options="$unitOptions" />
        @endif
        @if ($this->discountEnabled())
          <x-ui.money-input keypad wire:model="line.discount" :label="__('Discount')" />
        @endif
        <x-ui.textarea wire:model="line.note" :label="__('Note')" rows="2" maxlength="255" />
      </div>
    @endif
    <x-slot:footer>
      <div class="flex gap-2">
        <x-ui.button variant="ghost" class="text-pos-danger" icon="heroicon-m-trash"
          wire:click="removeLine({{ (int) ($line['id'] ?? 0) }})" data-test="pos-line-remove">{{ __('Remove') }}</x-ui.button>
        <x-ui.button class="flex-1" wire:click="saveLine" loading data-test="pos-line-save">{{ __('Save') }}</x-ui.button>
      </div>
    </x-slot:footer>
  </x-ui.sheet>

  @include('livewire.app.pos.partials.member-sheet')

  @if ($tables->isNotEmpty())
    <x-ui.sheet name="table" :title="__('Table')">
      <x-ui.list>
        <x-ui.list-item :title="__('No table')" wire:click="selectTable(null)" data-test="pos-table-none">
          @if (! $table)
            <x-slot:trailing><x-ui.badge color="primary">{{ __('Selected') }}</x-ui.badge></x-slot:trailing>
          @endif
        </x-ui.list-item>
        @foreach ($tables as $item)
          <x-ui.list-item wire:key="pos-table-{{ $item->id }}" :title="$item->number" wire:click="selectTable({{ $item->id }})"
            data-test="pos-table-{{ $item->id }}">
            @if ($table?->id === $item->id)
              <x-slot:trailing><x-ui.badge color="primary">{{ __('Selected') }}</x-ui.badge></x-slot:trailing>
            @endif
          </x-ui.list-item>
        @endforeach
      </x-ui.list>
    </x-ui.sheet>
  @endif

  @if ($this->discountEnabled())
    <x-ui.sheet name="discount" :title="__('Discount')">
      <x-ui.money-input keypad wire:model="discountAmount" :label="__('Manual Discount')" data-test="pos-discount-input" />
      @if ($voucherCode)
        <p class="mt-2 text-xs text-pos-muted">{{ __('A manual discount replaces the voucher.') }}</p>
      @endif
      <x-slot:footer>
        <x-ui.button block wire:click="applyDiscount" loading data-test="pos-discount-apply">{{ __('Apply') }}</x-ui.button>
      </x-slot:footer>
    </x-ui.sheet>
  @endif

  @if ($this->voucherEnabled())
    <x-ui.sheet name="voucher" :title="__('Voucher')">
      <div class="space-y-4">
        <x-ui.input wire:model="voucherCode" :label="__('Voucher code')" :error="$voucherError" autocapitalize="characters"
          data-test="pos-voucher-input" />
        @if ($voucherError)
          <p class="text-sm text-pos-danger" data-test="pos-voucher-error">{{ $voucherError }}</p>
        @endif
        @php $vouchers = $cart->availableVouchers(); @endphp
        @if ($vouchers->isNotEmpty())
          <x-ui.section-header :title="__('Available vouchers')" />
          <x-ui.list inset>
            @foreach ($vouchers as $voucher)
              <x-ui.list-item wire:key="pos-voucher-{{ $voucher->id }}" icon="heroicon-o-ticket" :title="$voucher->code"
                :subtitle="$voucher->name" wire:click="applyVoucher({{ \Illuminate\Support\Js::from($voucher->code) }})" data-test="pos-voucher-{{ $voucher->id }}" />
            @endforeach
          </x-ui.list>
        @endif
      </div>
      <x-slot:footer>
        <div class="flex gap-2">
          @if ($voucherCode)
            <x-ui.button variant="ghost" class="text-pos-danger" wire:click="removeVoucher" @click="sheet = null">{{ __('Remove') }}</x-ui.button>
          @endif
          <x-ui.button class="flex-1" wire:click="applyVoucher" loading data-test="pos-voucher-apply">{{ __('Apply') }}</x-ui.button>
        </div>
      </x-slot:footer>
    </x-ui.sheet>
  @endif

  @if ($this->allows('use friend price') || $friend)
    <x-ui.sheet name="custom-total" :title="__('Custom total')">
      <div class="space-y-4">
        <p class="text-sm text-pos-muted">
          {{ __('Normal total') }}: <span class="pos-num font-semibold">{{ price_format((float) $totals['normal_amount_due']) }}</span>
        </p>
        <x-ui.money-input keypad wire:model="customTotal" :label="__('Custom total')" required data-test="pos-custom-total-input" />
        <x-ui.input wire:model="friendReason" :label="__('Reason')" maxlength="255" required data-test="pos-friend-reason-input" />
      </div>
      <x-slot:footer>
        <div class="flex gap-2">
          @if ($friend)
            <x-ui.button variant="ghost" class="text-pos-danger" wire:click="clearCustomTotal">{{ __('Remove') }}</x-ui.button>
          @endif
          <x-ui.button class="flex-1" wire:click="applyCustomTotal" loading data-test="pos-custom-total-apply">{{ __('Apply') }}</x-ui.button>
        </div>
      </x-slot:footer>
    </x-ui.sheet>
  @endif

  <x-ui.sheet name="note" :title="__('Order note')">
    <x-ui.textarea wire:model="orderNote" :label="__('Note')" rows="3" maxlength="255" data-test="pos-note-input" />
    <x-slot:footer>
      <x-ui.button block wire:click="saveNote" loading data-test="pos-note-save">{{ __('Save') }}</x-ui.button>
    </x-slot:footer>
  </x-ui.sheet>

  <x-ui.confirm-sheet name="clear-cart" :title="__('Clear the cart?')" :message="__('All items and order details are removed.')"
    action="clear" danger :confirm-label="__('Clear')" />

  @unless ($pane)
    @include('livewire.app.pos.partials.menu')
    @include('livewire.app.shift.partials.reminder')
    <div class="pos:visible">@include('mobile.offline.pos', ['screen' => 'cart'])</div>
  @endunless
</div>
