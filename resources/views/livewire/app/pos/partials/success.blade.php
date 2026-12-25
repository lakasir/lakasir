{{--
  The recorded sale, rendered by Alpine (pos.js, appPos) from the outbox record of this device (stored online, or
  queued offline and waiting to be sent), else from the server summary of a stored sale. Print the receipt, new sale.
  $pane: the success state of the catalog's payment modal (× and New sale close it); otherwise app.pos.success.
--}}
@php
  $pane = $pane ?? false;
@endphp
<div data-test="pos-success" @class(['flex h-full min-h-0 flex-col' => $pane])>
  @if ($pane)
    <x-ui.top-bar inline :title="__('Payment successful!')" close-action="newSale()" />
  @else
    <x-ui.top-bar :title="__('Payment successful!')" />
    @include('livewire.app.pos.partials.offline-notice')
  @endif

  <div @class(['min-h-0 flex-1 overflow-y-auto' => $pane])>
    <div x-show="!ready"><x-ui.skeleton variant="list" :count="3" /></div>
    <div x-cloak x-show="ready && !sale">
      <x-ui.empty-state icon="heroicon-o-receipt-refund" :title="__('This sale is not on this device.')" data-test="payment-success-missing">
        <x-ui.button @click="newSale()">{{ __('New sale') }}</x-ui.button>
      </x-ui.empty-state>
    </div>
    <template x-if="ready && sale">
      <x-ui.page>
        <div class="flex flex-col items-center gap-1 pt-2 text-center" data-test="payment-success">
          <x-ui.icon name="heroicon-s-check-badge" class="h-16 w-16 text-pos-primary" />
          <h2 class="mt-2 text-xl font-bold">{{ __('Payment successful!') }}</h2>
          <p class="mt-2 text-pos-muted" x-text="sale.is_cash ? t('Total change') : t('Total payment')"></p>
          <p class="pos-num text-4xl font-bold" data-test="payment-success-headline"
            x-text="money(sale.is_cash ? sale.money_changes : sale.amount_due)"></p>
          <p x-show="sale.is_credit" class="text-sm text-pos-muted">{{ __('Recorded as a receivable.') }}</p>
          <span x-show="sale.status !== 'synced'" class="mt-2" data-test="payment-success-queued">
            <x-ui.badge color="warning"><span x-text="statusLabel(sale.status)"></span></x-ui.badge>
          </span>
          <p x-show="sale.status !== 'synced'" class="mt-1 max-w-xs text-xs text-pos-muted">{{ __('The sale is saved on this device and sent when the connection is back.') }}</p>
        </div>

        <x-ui.card :padding="false">
          <dl class="divide-y divide-pos-border">
            <x-ui.detail :label="__('Cash received')" x-show="sale.is_cash"><span class="pos-num" x-text="money(sale.payed_money)"></span></x-ui.detail>
            <x-ui.detail :label="__('Ref Number')"><span x-text="sale.code" data-test="payment-success-code"></span></x-ui.detail>
            <x-ui.detail :label="__('Payment method')"><span x-text="sale.method || '—'"></span></x-ui.detail>
            <x-ui.detail :label="__('Payment time')"><span x-text="saleTime(sale)"></span></x-ui.detail>
            <x-ui.detail :label="__('Cashier')"><span x-text="sale.cashier"></span></x-ui.detail>
            <x-ui.detail :label="__('Total payment')"><span class="pos-num" x-text="money(sale.amount_due)"></span></x-ui.detail>
          </dl>
        </x-ui.card>

        <div x-show="sale.id && online">
          <x-ui.button variant="ghost" block icon="heroicon-m-document-text" :href="route('app.pos.history')"
            x-bind:href="sale.id ? urls.receipt.replace('__ID__', sale.id) : null">{{ __('View receipt') }}</x-ui.button>
        </div>
      </x-ui.page>
    </template>
  </div>

  <div x-cloak x-show="ready">
    <x-ui.action-bar :docked="$pane">
      <x-ui.button variant="secondary" class="flex-1" icon="heroicon-m-printer" @click="print()" x-bind:disabled="!sale"
        data-test="payment-print">{{ __('Print') }}</x-ui.button>
      <x-ui.button class="flex-1" @click="newSale()" data-test="payment-new-sale">{{ __('New sale') }}</x-ui.button>
    </x-ui.action-bar>
  </div>
</div>
