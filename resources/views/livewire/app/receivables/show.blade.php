@php
  $receivable = $this->receivable;
  $presenter = \App\Livewire\App\Purchasings\PurchasingPresenter::class;
  $canSeePayments = $this->canSeePayments();
@endphp
<div>
  <x-ui.top-bar :title="'#' . ($receivable->selling?->code ?? $recordId)" :back="route('app.receivables.index')" />

  <x-ui.page>
    <x-ui.status-row>
      <x-ui.status-badge :status="$receivable->paymentStatus() === 'paid' ? 'paid_off' : $receivable->paymentStatus()" data-test="receivable-status" />
    </x-ui.status-row>

    <x-ui.card :padding="false">
      <dl class="divide-y divide-pos-border">
        <x-ui.detail :label="__('Member')" :value="$receivable->member?->name ?? '—'" />
        <x-ui.detail :label="__('Email')" :value="$receivable->member?->email ?: '—'" />
        <x-ui.detail :label="__('Total receivable')"><x-ui.money :amount="(float) $receivable->total_receivable" /></x-ui.detail>
        <x-ui.detail :label="__('Rest receivable')"><x-ui.money :amount="(float) $receivable->rest_receivable" /></x-ui.detail>
        <x-ui.detail :label="__('Due date')" :value="$presenter::date($receivable->due_date)" />
        <x-ui.detail :label="__('Last billing date')" :value="$presenter::date($receivable->last_billing_date)" />
      </dl>
    </x-ui.card>

    @if ($this->canAddPayment())
      <x-ui.detail-actions>
        <x-ui.button icon="heroicon-m-credit-card" wire:click="openAddPayment" loading data-test="receivable-add-payment">
          {{ __('Add payment') }}
        </x-ui.button>
      </x-ui.detail-actions>
    @endif

    @if ($canSeePayments)
      <x-ui.tabs wire:model.live="tab" variant="segmented"
        :options="['items' => __('Receivable items'), 'payments' => __('Receivable payments')]" />
    @else
      <x-ui.section-header :title="__('Receivable items')" />
    @endif

    @if ($tab === 'items' || ! $canSeePayments)
      <section class="space-y-2" data-test="receivable-items">
        @if ($receivable->receivableItems->isEmpty())
          <x-ui.empty-state compact icon="heroicon-o-shopping-bag" :title="__('No items yet')" />
        @else
          <x-ui.list inset>
            @foreach ($receivable->receivableItems as $line)
              <x-ui.list-item wire:key="receivable-item-{{ $line->id }}" :title="$line->product?->name ?? __('Deleted product')"
                :image="$line->product?->hero_image" :meta="price_format((float) $line->subtotal)"
                :subtitle="((float) $line->amount + 0) . ' × ' . price_format((float) $line->price)" />
            @endforeach
          </x-ui.list>
        @endif
      </section>
    @else
      <section class="space-y-2" data-test="receivable-payments">
        @if ($receivable->receivablePayments->isEmpty())
          <x-ui.empty-state compact icon="heroicon-o-banknotes" :title="__('No payments yet')" />
        @else
          <x-ui.list inset>
            @foreach ($receivable->receivablePayments as $payment)
              <x-ui.list-item wire:key="receivable-payment-{{ $payment->id }}" data-test="payment-{{ $payment->id }}"
                :title="$payment->paymentMethod?->name ?? '—'" :meta="price_format((float) $payment->amount)"
                :subtitle="$presenter::date($payment->date) . ' · ' . ($payment->user?->name ?? '—')" icon="heroicon-o-banknotes">
                <span class="mt-0.5 block text-xs text-pos-muted">{{ __('Last receivable') }}: {{ price_format((float) $payment->last_receivable) }}</span>
                @if ($this->canEditPayment($payment) || $this->canDeletePayment($payment))
                  <span class="mt-2 flex justify-end gap-1">
                    @if ($this->canEditPayment($payment))
                      <x-ui.button size="sm" variant="secondary" icon="heroicon-m-pencil-square"
                        wire:click="openEditPayment({{ $payment->id }})" data-test="payment-edit-{{ $payment->id }}">{{ __('Edit') }}</x-ui.button>
                    @endif
                    @if ($this->canDeletePayment($payment))
                      <x-ui.icon-button icon="heroicon-m-trash" variant="danger" size="sm" :label="__('Delete')"
                        wire:click="confirmDelete({{ $payment->id }}, {{ \Illuminate\Support\Js::from(price_format((float) $payment->amount)) }})"
                        data-test="payment-delete-{{ $payment->id }}" />
                    @endif
                  </span>
                @endif
              </x-ui.list-item>
            @endforeach
          </x-ui.list>
        @endif
      </section>
    @endif
  </x-ui.page>

  <x-ui.sheet name="payment" :title="$editingPaymentId ? __('Edit payment') : __('Add payment')">
    <form wire:submit="savePayment" id="receivable-payment-form" class="space-y-4">
      <x-ui.select wire:model="payment.payment_method_id" :label="__('Payment method')" :options="$this->paymentMethods"
        :placeholder="__('Choose')" required />
      <x-ui.money-input wire:model="payment.amount" :label="__('Amount')"
        :hint="__('Rest receivable') . ': ' . price_format((float) $receivable->rest_receivable)" required />
      <x-ui.date-input wire:model="payment.date" :label="__('Date')" required />
    </form>
    <x-slot:footer>
      <x-ui.button type="submit" form="receivable-payment-form" block loading="savePayment">{{ __('Save') }}</x-ui.button>
    </x-slot:footer>
  </x-ui.sheet>
</div>
