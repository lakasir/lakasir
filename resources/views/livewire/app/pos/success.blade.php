{{--
  Payment success (app.pos.success): the recorded sale, print the receipt, new sale.
  $pane: the success state of the app.pos payment modal (Pos\Pane); × and "New sale" close it, back to the cart.
--}}
@php
  $selling = $this->selling;
  $isCash = $this->isCash();
  $isCredit = (bool) $selling->paymentMethod?->is_credit;
  $tz = app(\App\Services\MobileApp\Pos\PosShift::class)->timezone();
@endphp
<div data-test="pos-success" @class(['flex h-full min-h-0 flex-col' => $pane])>
  <x-ui.top-bar :title="__('Payment successful!')" :inline="$pane" :close-click="$pane ? '$parent.show(\'cart\')' : null" />

  <div @class(['min-h-0 flex-1 overflow-y-auto' => $pane])>
    <x-ui.page>
      <div class="flex flex-col items-center gap-1 pt-2 text-center" data-test="payment-success">
        <x-ui.icon name="heroicon-s-check-badge" class="h-16 w-16 text-pos-primary" />
        <h2 class="mt-2 text-xl font-bold">{{ __('Payment successful!') }}</h2>
        <p class="mt-2 text-pos-muted">{{ $isCash ? __('Total change') : __('Total payment') }}</p>
        <p class="pos-num text-4xl font-bold" data-test="payment-success-headline">
          {{ price_format((float) ($isCash ? $selling->money_changes : $selling->grand_total_price)) }}
        </p>
        @if ($isCredit)
          <p class="text-sm text-pos-muted">{{ __('Recorded as a receivable.') }}</p>
        @endif
      </div>

      <x-ui.card :padding="false">
        <dl class="divide-y divide-pos-border">
          @if ($isCash)
            <x-ui.detail :label="__('Cash received')"><x-ui.money :amount="(float) $selling->payed_money" /></x-ui.detail>
          @endif
          <x-ui.detail :label="__('Ref Number')" :value="$selling->code" />
          <x-ui.detail :label="__('Payment method')" :value="$selling->paymentMethod?->name ?? '—'" />
          <x-ui.detail :label="__('Payment time')" :value="$selling->created_at?->copy()->setTimezone($tz)->translatedFormat('j M Y, H:i')" />
          <x-ui.detail :label="__('Cashier')" :value="$selling->user?->name ?: $selling->user?->email" />
          <x-ui.detail :label="__('Total payment')"><x-ui.money :amount="(float) $selling->grand_total_price" /></x-ui.detail>
        </dl>
      </x-ui.card>

      <x-ui.button variant="ghost" block icon="heroicon-m-document-text"
        :href="route('app.pos.history.show', ['record' => $selling->id])">{{ __('View receipt') }}</x-ui.button>
    </x-ui.page>
  </div>

  <x-ui.action-bar :docked="$pane">
    <x-ui.button variant="secondary" class="flex-1" icon="heroicon-m-printer"
      @click="appPosPrint('receipt', {{ $selling->id }})" data-test="payment-print">{{ __('Print') }}</x-ui.button>
    @if ($pane)
      <x-ui.button class="flex-1" wire:click="$parent.show('cart')" data-test="payment-new-sale">{{ __('New sale') }}</x-ui.button>
    @else
      <x-ui.button class="flex-1" :href="route('app.pos')" data-test="payment-new-sale">{{ __('New sale') }}</x-ui.button>
    @endif
  </x-ui.action-bar>

  @include('livewire.app.pos.partials.print')
  @unless ($pane)
    @include('mobile.offline.pos', ['screen' => 'success'])
  @endunless
</div>
