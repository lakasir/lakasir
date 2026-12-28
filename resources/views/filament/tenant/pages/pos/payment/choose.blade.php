{{-- Payment, choose step: amount due, method list, the panel for the chosen method. Alpine scope: payment/flow. --}}
@php
  $methods = $this->paymentMethodList;
  $due = (float) ($this->paymentSeen['amount_due'] ?? 0);
  $quick = $this->paymentQuickAmounts($due);
  $hasCredit = collect($methods)->contains('is_credit', true);
  $member = $hasCredit ? $this->paymentMember : null;
  $icons = [
      'cash' => 'heroicon-m-banknotes',
      'qr' => 'heroicon-m-qr-code',
      'other' => 'heroicon-m-credit-card',
      'credit' => 'heroicon-m-calendar-days',
  ];
@endphp
<div class="flex flex-col gap-4">
  {{-- Where the order came from: it decides which methods are offered --}}
  <div>
    <p class="mb-2 text-sm text-pos-muted">{{ __('Sales channel') }}</p>
    <div class="grid grid-cols-3 gap-2" role="radiogroup" aria-label="{{ __('Sales channel') }}">
      @foreach (\App\Enums\SalesChannel::cases() as $case)
        <button type="button" wire:key="payment-channel-{{ $case->value }}" role="radio"
          data-test="payment-channel-{{ $case->value }}" :aria-checked="channel === @js($case->value)"
          class="h-10 border px-2 text-sm font-semibold"
          :class="channel === @js($case->value) ? 'border-pos-primary bg-pos-primary text-white' : 'border-pos-border bg-pos-fill'"
          @click="pickChannel(@js($case->value))">
          {{ $case->label() }}
        </button>
      @endforeach
    </div>
  </div>

  {{-- Gross → fee → net of a delivery order, as the shop's settings decide it --}}
  <div x-cloak x-show="feeVisible" class="flex flex-col gap-1 border border-pos-border bg-pos-fill px-4 py-3 text-sm"
    data-test="payment-fee">
    <div class="flex justify-between gap-3">
      <span class="text-pos-muted">{{ __('Gross') }}</span>
      <span class="pos-num" x-text="posMoney(due)" data-test="payment-fee-gross"></span>
    </div>
    <div class="flex justify-between gap-3">
      <span class="text-pos-muted">
        {{ __('Platform fee') }} <span class="pos-num" x-text="feePercent + '%'"></span>
      </span>
      <span class="pos-num" x-text="'-' + posMoney(fee)" data-test="payment-fee-amount"></span>
    </div>
    <div class="flex justify-between gap-3 border-t border-pos-border pt-1 font-semibold">
      <span>{{ __('Net received') }}</span>
      <span class="pos-num" x-text="posMoney(due - fee)" data-test="payment-fee-net"></span>
    </div>
  </div>

  {{-- Amount due --}}
  <div class="flex items-baseline justify-between gap-3 border-b border-pos-border pb-3">
    <span class="text-pos-muted">{{ __('Amount due') }}</span>
    <span class="pos-num text-2xl font-bold" data-test="payment-due" x-text="posMoney(due)">
      {{ number_format($due, 0, ',', '.') }}
    </span>
  </div>

  {{-- Methods --}}
  @if (count($methods) === 0)
    <div class="flex flex-col items-center gap-2 py-6 text-center text-pos-muted" data-test="payment-no-methods">
      <x-filament::icon icon="heroicon-o-information-circle" class="h-10 w-10" />
      <p>{{ __('No payment methods. Add one in the admin panel.') }}</p>
    </div>
  @else
    <div class="flex flex-col gap-2" role="radiogroup" aria-label="{{ __('Payment method') }}">
      @foreach ($methods as $method)
        @php
          $kind = $method['is_credit'] ? 'credit' : $method['type'];
        @endphp
        <button type="button" wire:key="payment-method-{{ $method['id'] }}" role="radio"
          :aria-checked="method === {{ $method['id'] }}" data-test="payment-method-{{ $method['id'] }}"
          class="flex items-center gap-3 border bg-pos-fill px-4 py-3 text-left"
          :class="method === {{ $method['id'] }} ? 'border-pos-primary text-pos-primary' : 'border-transparent'"
          @click="select({{ $method['id'] }})">
          <x-filament::icon :icon="$icons[$kind] ?? $icons['other']" class="h-5 w-5" />
          <span class="flex-1 text-base">{{ $method['name'] }}</span>
          @if ($method['is_credit'])
            <span class="text-xs text-pos-muted">{{ __('Credit') }}</span>
          @endif
          <x-filament::icon x-show="method === {{ $method['id'] }}" icon="heroicon-m-check-circle"
            class="h-5 w-5 text-pos-primary" />
        </button>
      @endforeach
    </div>

    <p x-show="!current" class="text-center text-sm text-pos-muted">{{ __('Choose a payment method') }}</p>

    {{-- Cash: amount received, change, quick amounts, keypad --}}
    <div x-cloak x-show="kind === 'cash'" class="flex flex-col gap-3" data-test="payment-cash">
      <div tabindex="0" class="flex items-center gap-3 border border-pos-border bg-pos-fill px-4 py-3 outline-none focus-visible:ring-2 focus-visible:ring-pos-primary">
        <span class="text-pos-muted">{{ __('Cash received') }}</span>
        <span class="pos-num flex-1 text-right text-2xl" :class="paid === '' ? 'text-pos-muted' : ''"
          x-text="posMoney(paidAmount)" data-test="payment-paid"></span>
      </div>
      <div class="flex items-center justify-between" data-test="payment-change">
        <span :class="enough ? 'text-pos-muted' : 'text-pos-danger'"
          x-text="enough ? @js(__('Change')) : @js(__('Not enough'))"></span>
        <span class="pos-num text-lg font-bold" :class="enough ? 'text-pos-success' : 'text-pos-danger'"
          x-text="posMoney(enough ? paidAmount - due : due - paidAmount)"></span>
      </div>

      @if ($quick !== [])
        <div>
          <p class="mb-2 text-sm text-pos-muted">{{ __('Quick amount') }}</p>
          <div class="grid grid-cols-3 gap-2">
            @foreach ($quick as $amount)
              <button type="button" wire:key="payment-quick-{{ (int) $amount }}"
                data-test="payment-quick-{{ (int) $amount }}" class="pos-num h-10 border px-2 text-sm font-semibold"
                :class="paidAmount === {{ $amount }} ? 'border-pos-primary bg-pos-primary-soft text-pos-primary' :
                    'border-pos-border bg-pos-fill'"
                @click="setAmount({{ $amount }})" x-text="posMoney({{ $amount }})"></button>
            @endforeach
          </div>
        </div>
      @endif

      <x-pos.keypad model="paid" x-on:pos-keypad-enter="$refs.paySubmit.click()" />
    </div>

    {{-- QR: the method's QRIS image --}}
    <div x-cloak x-show="kind === 'qr'" class="flex flex-col items-center gap-3 text-center" data-test="payment-qr">
      <p class="text-lg font-semibold">{{ $this->shopName() }}</p>
      <template x-if="kind === 'qr' && current.qris_image_url">
        <div class="relative flex aspect-square w-full max-w-[280px] items-center justify-center">
          <div x-show="img === 'loading'" class="absolute inset-0 flex items-center justify-center">
            <x-filament::loading-indicator class="h-8 w-8 text-pos-primary" />
          </div>
          <img :src="current.qris_image_url" alt="QRIS" class="h-full w-full object-contain"
            x-show="img === 'loaded'" x-init="if ($el.complete && $el.naturalWidth) img = 'loaded'"
            @load="img = 'loaded'" x-on:error="img = 'failed'" data-test="payment-qris-image" />
          <div x-show="img === 'failed'" class="flex flex-col items-center gap-2 text-pos-muted"
            data-test="payment-qris-failed">
            <x-filament::icon icon="heroicon-o-photo" class="h-10 w-10" />
            <p>{{ __('The QRIS image could not be loaded.') }}</p>
          </div>
        </div>
      </template>
      <template x-if="kind === 'qr' && !current.qris_image_url">
        <div class="flex flex-col items-center gap-2 py-4 text-pos-muted" data-test="payment-qris-missing">
          <x-filament::icon icon="heroicon-o-qr-code" class="h-10 w-10" />
          <p>{{ __('No QRIS image set for this method') }}</p>
        </div>
      </template>
      <p class="text-pos-muted">{{ __('Scan this QR code') }}</p>
      <p class="text-sm text-pos-muted">{{ __('Check that the payment arrived, then tap Payment received.') }}</p>
    </div>

    {{-- Other (card, transfer, wallet): confirm --}}
    <div x-cloak x-show="kind === 'other'" class="flex flex-col items-center gap-2 py-4 text-center text-pos-muted"
      data-test="payment-other">
      <x-filament::icon icon="heroicon-o-credit-card" class="h-10 w-10" />
      <p x-text="@js(__('Confirm the customer has paid with :method.', ['method' => '__METHOD__'])).replace('__METHOD__', current?.name ?? '')">
      </p>
    </div>

    {{-- Credit: member + due date, nothing paid now --}}
    @if ($hasCredit)
      <div x-cloak x-show="kind === 'credit'" class="flex flex-col gap-3" data-test="payment-credit">
        @if ($member)
          <div class="flex items-center gap-3 border border-pos-border bg-pos-fill px-4 py-3">
            <x-filament::icon icon="heroicon-m-user" class="h-5 w-5 text-pos-muted" />
            <div class="min-w-0 flex-1">
              <p class="text-xs text-pos-muted">{{ __('Member') }}</p>
              <p class="truncate font-semibold">{{ $member->name }}</p>
            </div>
            <button type="button" class="text-sm font-semibold text-pos-primary" @click="chooseMember()">
              {{ __('Change') }}
            </button>
          </div>
        @else
          <div class="flex flex-col items-start gap-2 border border-pos-danger px-4 py-3"
            data-test="payment-credit-no-member">
            <p class="text-pos-danger">{{ __('Choose a member first') }}</p>
            <p class="text-sm text-pos-muted">{{ __('A credit sale is owed by a member.') }}</p>
            <button type="button" class="h-10 border border-pos-input-border px-4 text-sm font-semibold hover:bg-pos-fill"
              @click="chooseMember()">
              {{ __('Choose member') }}
            </button>
          </div>
        @endif

        <label class="flex flex-col gap-1">
          <span class="text-sm text-pos-muted">{{ __('Due date') }}</span>
          <input type="date" x-model="dueDate" min="{{ now(\App\Models\Tenants\Profile::currentTimezone())->toDateString() }}" data-test="payment-due-date"
            class="h-11 border border-pos-input-border bg-pos-surface px-3 text-pos-text focus:border-pos-primary focus:ring-0" />
        </label>
        <p class="text-sm text-pos-muted">{{ __('Nothing is paid now; the total is recorded as a receivable.') }}</p>
      </div>
    @endif
  @endif
</div>
