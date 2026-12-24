{{--
  Payment (app.pos.payment). Steps: choose → (redirect to app.pos.success) | rejected | error.
  The choose step works on $seen (the totals snapshot); its amount_due goes to the server as expected_total.
  $pane: rendered in the payment modal of the app.pos pane (Pos\Pane); × and "Back to cart" close it, success is the
  modal's success state. The full page sends 840px+ to app.pos?pay=1 (hidden meanwhile, no flash).
--}}
@php
  $due = (float) ($seen['amount_due'] ?? 0);
  $quick = $this->quickAmounts();
  $channelKey = $seen['channel'] ?? 'direct';
  $hasCredit = collect($methods)->contains('is_credit', true);
  $member = $hasCredit ? $this->cart->member() : null;
  $shopName = app(\App\Services\MobileApp\Pos\PosReceipts::class)->shopName();
  $icons = ['cash' => 'heroicon-m-banknotes', 'qr' => 'heroicon-m-qr-code', 'other' => 'heroicon-m-credit-card', 'credit' => 'heroicon-m-calendar-days'];
  $title = match ($step) {
      'rejected' => ($rejection['total_changed'] ?? false) ? __('The total changed') : __('The sale was not accepted'),
      default => __('Payment'),
  };
@endphp
<div data-test="pos-payment" @class(['flex h-full min-h-0 flex-col' => $pane, 'pos:invisible' => !$pane])
  @unless ($pane) x-init="const wideCashier = () => wide && Livewire.navigate(@js(route('app.pos', ['pay' => 1]))); wideCashier(); $watch('wide', wideCashier)" @endunless
  x-data="{
    method: $wire.entangle('methodId'),
    paid: '',
    dueDate: $wire.entangle('dueDate'),
    img: 'loading',
    sending: false,
    get methods() { return $wire.methods ?? [] },
    get current() { return this.methods.find(m => m.id === this.method) ?? null },
    get kind() { return this.current ? (this.current.is_credit ? 'credit' : this.current.type) : null },
    get due() { return Number($wire.seen?.amount_due ?? 0) },
    get paidAmount() { return Number(this.paid || 0) },
    get enough() { return this.paidAmount + 0.0001 >= this.due },
    get canPay() {
        if (this.sending || !this.current) return false;
        if (this.kind === 'cash') return this.enough;
        if (this.kind === 'credit') return !!$wire.hasMember && !!this.dueDate;
        return true;
    },
    select(id) { if (this.method !== id) { this.method = id; this.img = 'loading'; } },
    setAmount(amount) { this.paid = amount > 0 ? String(Math.ceil(amount)) : '' },
    async submit() {
        if (!this.canPay) return;
        this.sending = true;
        const payed = this.kind === 'cash' ? this.paidAmount : (this.kind === 'credit' ? 0 : this.due);
        try {
            await $wire.pay(this.method, payed, this.kind === 'credit' ? this.dueDate : null, this.due);
        } finally {
            this.sending = false;
        }
    },
}">
  <x-ui.top-bar :title="$title" :back="$pane ? null : route('app.pos.cart')" :inline="$pane"
    :close-click="$pane ? '$parent.show(\'cart\')' : null" />

  <div x-cloak x-show="sending" class="fixed inset-0 z-40 flex flex-col items-center justify-center gap-4 bg-pos-surface/95"
    data-test="payment-wait">
    <x-ui.spinner class="h-10 w-10 text-pos-primary" />
    <p class="text-lg text-pos-muted">{{ __('Please wait') }}</p>
  </div>

  <div @class(['min-h-0 flex-1 overflow-y-auto' => $pane]) data-test="pos-payment-body">
    <x-ui.page>
      @if ($step === 'rejected')
        @php
          $server = $rejection['server'] ?? [];
          $rate = rtrim(rtrim(number_format((float) ($server['tax'] ?? 0), 2, '.', ''), '0'), '.');
          $rows = [
              [__('Subtotal'), $seen['subtotal'] ?? 0, $server['subtotal'] ?? 0, false],
              [__('Discount per items'), $seen['total_discount_per_item'] ?? 0, $server['total_discount_per_item'] ?? 0, false],
              [__('Discount'), $seen['discount_price'] ?? 0, $server['discount_price'] ?? 0, false],
              [__('Tax (:rate%)', ['rate' => $rate]), $seen['tax_price'] ?? 0, $server['tax_price'] ?? 0, false],
              [__('Total'), $seen['amount_due'] ?? 0, $server['amount_due'] ?? 0, true],
          ];
        @endphp
        <x-ui.card data-test="payment-rejected">
          <ul class="space-y-1 text-sm text-pos-danger" data-test="payment-rejected-messages">
            @foreach ($rejection['messages'] ?? [] as $message)
              <li>{{ $message }}</li>
            @endforeach
          </ul>
          <p class="mt-2 text-sm text-pos-muted">{{ __('Nothing was charged. Go back to the cart, check it, and pay again.') }}</p>
          <table class="mt-3 w-full text-sm">
            <thead>
              <tr class="text-pos-muted">
                <th></th>
                <th class="py-1 text-right font-normal">{{ __('You saw') }}</th>
                <th class="py-1 text-right font-normal">{{ __('On the server') }}</th>
              </tr>
            </thead>
            <tbody>
              @foreach ($rows as [$label, $saw, $actual, $bold])
                <tr @class(['text-base font-bold' => $bold])>
                  <td @class(['py-1.5', 'text-pos-muted' => !$bold])>{{ $label }}</td>
                  <td class="pos-num py-1.5 text-right">{{ price_format((float) $saw) }}</td>
                  <td @class(['pos-num py-1.5 text-right', 'text-pos-danger' => abs((float) $saw - (float) $actual) > 0.009])
                    data-test="payment-server-{{ $loop->index }}">{{ price_format((float) $actual) }}</td>
                </tr>
              @endforeach
            </tbody>
          </table>
        </x-ui.card>
      @elseif ($step === 'error')
        <x-ui.empty-state icon="heroicon-o-exclamation-triangle" :title="$error" data-test="payment-error">
          <x-ui.button wire:click="retry" loading data-test="payment-retry">{{ __('Try again') }}</x-ui.button>
        </x-ui.empty-state>
      @else
        <x-ui.card :title="__('Sales channel')">
          <x-ui.chip-group>
            @foreach ($this->channels() as $case)
              <x-ui.chip wire:key="payment-channel-{{ $case->value }}" :active="($seen['channel'] ?? 'direct') === $case->value"
                wire:click="selectChannel('{{ $case->value }}')" data-test="payment-channel-{{ $case->value }}">{{ $case->label() }}</x-ui.chip>
            @endforeach
          </x-ui.chip-group>
          @if (($seen['channel'] ?? 'direct') !== 'direct')
            <dl class="mt-3 space-y-1 text-sm" data-test="payment-fee">
              <div class="flex justify-between gap-3">
                <dt class="text-pos-muted">{{ __('Gross') }}</dt>
                <dd class="pos-num">{{ price_format($due) }}</dd>
              </div>
              <div class="flex justify-between gap-3">
                <dt class="text-pos-muted">{{ __('Platform fee') }} {{ rtrim(rtrim(number_format((float) ($seen['fee_percent'] ?? 0), 2, '.', ''), '0'), '.') }}%</dt>
                <dd class="pos-num" data-test="payment-fee-amount">-{{ price_format((float) ($seen['fee'] ?? 0)) }}</dd>
              </div>
              <div class="flex justify-between gap-3 border-t border-pos-border pt-1 font-semibold">
                <dt>{{ __('Net received') }}</dt>
                <dd class="pos-num">{{ price_format($due - (float) ($seen['fee'] ?? 0)) }}</dd>
              </div>
            </dl>
          @endif
        </x-ui.card>

        <div class="flex items-baseline justify-between gap-3 border-b border-pos-border pb-3">
          <span class="text-pos-muted">{{ __('Amount due') }}</span>
          <span class="pos-num text-2xl font-bold" data-test="payment-due">{{ price_format($due) }}</span>
        </div>

        @if (count($methods) === 0)
          <x-ui.empty-state icon="heroicon-o-information-circle" :title="__('No payment methods. Add one in the admin panel.')"
            data-test="payment-no-methods" />
        @else
          <div class="grid grid-cols-2 gap-2 pos:grid-cols-3" role="radiogroup" aria-label="{{ __('Payment method') }}">
            @foreach ($methods as $method)
              @php $kind = $method['is_credit'] ? 'credit' : $method['type']; @endphp
              <button type="button" wire:key="payment-method-{{ $method['id'] }}" role="radio"
                :aria-checked="method === {{ $method['id'] }}" data-test="payment-method-{{ $method['id'] }}"
                class="flex items-center gap-2 border bg-pos-surface px-3 py-3 text-left text-sm font-semibold"
                :class="method === {{ $method['id'] }} ? 'border-pos-primary text-pos-primary' : 'border-pos-border'"
                @click="select({{ $method['id'] }})">
                <x-ui.icon :name="$icons[$kind] ?? $icons['other']" class="h-5 w-5 shrink-0" />
                <span class="min-w-0 flex-1 truncate">{{ $method['name'] }}</span>
                @if ($method['is_credit'])
                  <x-ui.badge>{{ __('Credit') }}</x-ui.badge>
                @endif
              </button>
            @endforeach
          </div>

          <x-ui.card x-cloak x-show="kind === 'cash'" wire:key="payment-cash-{{ $channelKey }}" data-test="payment-cash">
            <div class="space-y-3">
              <div class="flex items-center gap-3 border border-pos-border bg-pos-fill px-4 py-3">
                <span class="text-pos-muted">{{ __('Cash received') }}</span>
                <span class="pos-num flex-1 text-right text-2xl" :class="paid === '' ? 'text-pos-muted' : ''"
                  x-text="appMoney(paidAmount)" data-test="payment-paid"></span>
              </div>
              <div class="flex items-center justify-between" data-test="payment-change">
                <span :class="enough ? 'text-pos-muted' : 'text-pos-danger'"
                  x-text="enough ? @js(__('Change')) : @js(__('Not enough'))"></span>
                <span class="pos-num text-lg font-bold" :class="enough ? 'text-pos-success' : 'text-pos-danger'"
                  x-text="appMoney(enough ? paidAmount - due : due - paidAmount)"></span>
              </div>
              @if ($quick !== [])
                <div>
                  <p class="mb-2 text-sm text-pos-muted">{{ __('Quick amount') }}</p>
                  <div class="grid grid-cols-3 gap-2" data-test="payment-quick">
                    @foreach ($quick as $amount)
                      <x-ui.chip wire:key="payment-quick-{{ (int) $amount }}" class="pos-num justify-center"
                        @click="setAmount({{ $amount }})" x-bind:class="paidAmount === {{ $amount }} ? '!bg-pos-primary !text-white' : ''"
                        data-test="payment-quick-{{ (int) $amount }}">{{ price_format((float) $amount) }}</x-ui.chip>
                    @endforeach
                  </div>
                </div>
              @endif
              <x-ui.keypad model="paid" x-on:app-keypad-enter="submit()" />
            </div>
          </x-ui.card>

          <x-ui.card x-cloak x-show="kind === 'qr'" wire:key="payment-qr-{{ $channelKey }}" data-test="payment-qr">
            <div class="flex flex-col items-center gap-3 text-center">
              <p class="text-lg font-semibold">{{ $shopName }}</p>
              <template x-if="kind === 'qr' && current.qris_image_url">
                <div class="relative flex aspect-square w-full max-w-[280px] items-center justify-center">
                  <div x-show="img === 'loading'" class="absolute inset-0 flex items-center justify-center">
                    <x-ui.spinner class="h-8 w-8 text-pos-primary" />
                  </div>
                  <img :src="current.qris_image_url" alt="QRIS" class="h-full w-full object-contain" x-show="img === 'loaded'"
                    x-init="if ($el.complete && $el.naturalWidth) img = 'loaded'" @load="img = 'loaded'" x-on:error="img = 'failed'"
                    data-test="payment-qris-image" />
                  <p x-show="img === 'failed'" class="text-pos-muted">{{ __('The QRIS image could not be loaded.') }}</p>
                </div>
              </template>
              <template x-if="kind === 'qr' && !current.qris_image_url">
                <p class="py-4 text-pos-muted" data-test="payment-qris-missing">{{ __('No QRIS image set for this method') }}</p>
              </template>
              <p class="text-pos-muted">{{ __('Scan this QR code') }}</p>
              <p class="text-sm text-pos-muted">{{ __('Check that the payment arrived, then tap Payment received.') }}</p>
            </div>
          </x-ui.card>

          <x-ui.card x-cloak x-show="kind === 'other'" wire:key="payment-other-{{ $channelKey }}" data-test="payment-other">
            <p class="text-center text-pos-muted"
              x-text="@js(__('Confirm the customer has paid with :method.', ['method' => '__METHOD__'])).replace('__METHOD__', current?.name ?? '')"></p>
          </x-ui.card>

          @if ($hasCredit)
            <x-ui.card x-cloak x-show="kind === 'credit'" wire:key="payment-credit-{{ $channelKey }}" data-test="payment-credit">
              <div class="space-y-3">
                @if ($member)
                  <x-ui.list>
                    <x-ui.list-item icon="heroicon-o-user" :title="$member->name" :subtitle="__('Member')" @click="sheet = 'member'" chevron />
                  </x-ui.list>
                @else
                  <div class="space-y-2 border border-pos-danger px-4 py-3" data-test="payment-credit-no-member">
                    <p class="text-pos-danger">{{ __('Choose a member first') }}</p>
                    <p class="text-sm text-pos-muted">{{ __('A credit sale is owed by a member.') }}</p>
                    @if (\App\Services\MobileApp\Pos\PosCart::membersEnabled())
                      <x-ui.button variant="secondary" size="sm" @click="sheet = 'member'">{{ __('Choose member') }}</x-ui.button>
                    @endif
                  </div>
                @endif
                <x-ui.date-input wire:model="dueDate" :label="__('Due date')" min="{{ now()->toDateString() }}" data-test="payment-due-date" />
                <p class="text-sm text-pos-muted">{{ __('Nothing is paid now; the total is recorded as a receivable.') }}</p>
              </div>
            </x-ui.card>
          @endif
        @endif
      @endif
    </x-ui.page>
  </div>

  @if ($step === 'rejected')
    <x-ui.action-bar :docked="$pane">
      @if ($pane)
        <x-ui.button block wire:click="$parent.show('cart')" data-test="payment-back-to-cart">{{ __('Back to cart') }}</x-ui.button>
      @else
        <x-ui.button block :href="route('app.pos.cart')" data-test="payment-back-to-cart">{{ __('Back to cart') }}</x-ui.button>
      @endif
    </x-ui.action-bar>
  @elseif ($step === 'choose' && count($methods) > 0)
    <x-ui.action-bar :docked="$pane">
      <x-ui.button block size="lg" x-bind:disabled="!canPay" @click="submit()" data-test="payment-pay">
        <span x-show="kind === 'cash' || !kind">{{ __('Pay') }}</span>
        <span x-cloak x-show="kind === 'qr'">{{ __('Payment received') }}</span>
        <span x-cloak x-show="kind === 'other'">{{ __('Confirm payment') }}</span>
        <span x-cloak x-show="kind === 'credit'">{{ __('Record credit sale') }}</span>
      </x-ui.button>
    </x-ui.action-bar>
  @endif

  @include('livewire.app.pos.partials.member-sheet')
  @unless ($pane)
    <div class="pos:visible">@include('mobile.offline.pos', ['screen' => 'payment'])</div>
  @endunless
</div>
