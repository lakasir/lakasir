{{--
  Payment sheet (mobile app: payment_flow.dart). Owner: payment area (TakesPayment).

  Steps ($paymentStep): choose → success | rejected | error. "Please wait" covers the sheet while pay() runs.
  Opened by startPayment() (the cart's Pay button). The choose step works on $paymentSeen, the totals the
  cashier saw when it opened; their amount_due goes to the server as expected_total.
--}}
@php
  $step = $this->paymentStep;
  $title = match ($step) {
      'choose', 'error' => __('Payment'),
      'rejected' => ($this->paymentRejection['total_changed'] ?? false)
          ? __('The total changed')
          : __('The sale was not accepted'),
      default => null,
  };
@endphp
<div wire:key="pos-payment" data-test="pos-payment" x-data="{
    method: null,
    paid: '',
    dueDate: '',
    img: 'loading',
    sending: false,
    returnTo: null,
    get methods() { return $wire.paymentMethodList ?? [] },
    get current() { return this.methods.find(m => m.id === this.method) ?? null },
    get kind() { return this.current ? (this.current.is_credit ? 'credit' : this.current.type) : null },
    get due() { return Number($wire.paymentSeen?.amount_due ?? 0) },
    get channel() { return $wire.paymentSeen?.channel ?? 'direct' },
    get fee() { return Number($wire.paymentSeen?.fee ?? 0) },
    get feePercent() { return Number($wire.paymentSeen?.fee_percent ?? 0) },
    get feeVisible() { return this.channel !== 'direct' },
    get paidAmount() { return Number(this.paid || 0) },
    get enough() { return this.paidAmount + 0.0001 >= this.due },
    get hasMember() { return !!$wire.order?.member_id },
    get canPay() {
        if (this.sending || !this.current) return false;
        if (this.kind === 'cash') return this.enough;
        if (this.kind === 'credit') return this.hasMember && !!this.dueDate;
        return true;
    },
    reset() {
        this.returnTo = null;
        this.method = $wire.paymentMethodId;
        this.paid = '';
        this.dueDate = $wire.paymentDueDate ?? '';
        this.img = 'loading';
        this.sending = false;
    },
    select(id) {
        if (this.method === id) return;
        this.method = id;
        this.img = 'loading';
    },
    pickChannel(channel) {
        if (this.channel === channel) return;
        $wire.paymentSelectChannel(channel).then(() => this.reset());
    },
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
    // Credit without a member: pick one in the cart's member sheet, then come back to this method.
    chooseMember() {
        this.returnTo = this.method;
        sheet = 'member';
    },
    memberPicked() {
        if (this.returnTo === null) return;
        const m = this.returnTo;
        this.returnTo = null;
        $wire.startPayment(m);
    },
    init() {
        this.$watch('sheet', value => {
            if (value === 'payment') this.$nextTick(() => this.reset());
        });
    },
}" @pos-member-selected.window="memberPicked()">
  <x-pos.sheet name="payment" :title="$title" :dismissable="in_array($step, ['choose', 'error'], true)">
    {{-- Please wait: blocks the whole sheet (close button included) while the sale is sent --}}
    <div x-cloak x-show="sending" wire:loading.flex wire:target="pay"
      class="absolute inset-0 z-10 flex flex-col items-center justify-center gap-4 bg-pos-surface"
      data-test="payment-wait">
      <x-filament::loading-indicator class="h-10 w-10 text-pos-primary" />
      <p class="text-lg text-pos-muted">{{ __('Please wait') }}</p>
    </div>

    @switch($step)
      @case('success')
        @include('filament.tenant.pages.pos.payment.success')
      @break

      @case('rejected')
        @include('filament.tenant.pages.pos.payment.rejected')
      @break

      @case('error')
        @include('filament.tenant.pages.pos.payment.error')
      @break

      @default
        @include('filament.tenant.pages.pos.payment.choose')
    @endswitch

    <x-slot:footer>
      @switch($step)
        @case('success')
          <div class="flex flex-col gap-3">
            <button type="button" data-test="payment-print"
              class="flex h-11 items-center justify-center gap-2 border border-pos-input-border px-4 font-semibold hover:bg-pos-fill"
              @click="posPrint('receipt', {{ (int) ($this->paymentResult['id'] ?? 0) }})">
              <x-filament::icon icon="heroicon-m-printer" class="h-5 w-5" />
              {{ __('Print') }}
            </button>
            <button type="button" data-test="payment-new-sale"
              class="h-11 bg-pos-primary px-4 font-semibold text-white"
              @click="sheet = null; screen = 'catalog'">
              {{ __('New sale') }}
            </button>
          </div>
        @break

        @case('rejected')
          <button type="button" data-test="payment-back-to-cart"
            class="h-11 w-full bg-pos-primary px-4 font-semibold text-white"
            @click="sheet = null; if (!wide) screen = 'cart'">
            {{ __('Back to cart') }}
          </button>
        @break

        @case('error')
          <div class="flex gap-3">
            <button type="button" class="h-11 flex-1 border border-pos-input-border px-4 font-semibold hover:bg-pos-fill"
              @click="sheet = null">
              {{ __('Close') }}
            </button>
            <button type="button" data-test="payment-retry" class="h-11 flex-1 bg-pos-primary px-4 font-semibold text-white"
              wire:click="retryPayment" wire:loading.attr="disabled" wire:target="retryPayment">
              {{ __('Try again') }}
            </button>
          </div>
        @break

        @default
          @if (count($this->paymentMethodList) > 0)
            <button type="button" data-test="payment-pay"
              class="h-11 w-full bg-pos-primary px-4 font-semibold text-white disabled:opacity-50"
              :disabled="!canPay" @click="submit()" x-ref="paySubmit" wire:loading.attr="disabled" wire:target="pay">
              <span x-show="kind === 'cash' || !kind">{{ __('Pay') }}</span>
              <span x-cloak x-show="kind === 'qr'">{{ __('Payment received') }}</span>
              <span x-cloak x-show="kind === 'other'">{{ __('Confirm payment') }}</span>
              <span x-cloak x-show="kind === 'credit'">{{ __('Record credit sale') }}</span>
            </button>
          @endif
      @endswitch
    </x-slot:footer>
  </x-pos.sheet>
</div>
