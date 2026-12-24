@php
  use App\Features\ProductInitialPrice;
  $selling = $this->selling;
  $timezone = \App\Models\Tenants\Profile::get()->timezone ?? 'UTC';
  $isFnb = $this->about && $this->about->business_type === 'fnb';
  $member = $selling->member;
  $showCost = feature(ProductInitialPrice::class);
  $locked = $showCost && $this->initialPriceLocked();
@endphp
<div>
  <x-ui.top-bar :title="'#' . $selling->code" :back="route('app.sellings.index')" />

  <x-ui.page>
    <x-ui.status-row class="print:hidden">
      <x-ui.status-badge :status="\App\Livewire\App\Support\StatusBadge::paid((bool) $selling->is_paid)" data-test="selling-status" />
    </x-ui.status-row>

    <div id="app-selling-invoice" class="space-y-4">
      <x-ui.card :title="__('Selling details')" :padding="false" data-test="selling-details">
        <dl class="divide-y divide-pos-border">
          <x-ui.detail :label="__('Code')" :value="'#' . $selling->code" />
          @if ($isFnb)
            <x-ui.detail :label="__('Table')" :value="$selling->table?->number ?? 'N/A'" />
          @endif
          <x-ui.detail :label="__('Cashier')" :value="$selling->user?->name ?? '—'" />
          <x-ui.detail :label="__('Date')" :value="\Illuminate\Support\Carbon::parse($selling->date)->setTimezone($timezone)->format('d F Y H:i')" />
          <x-ui.detail :label="__('Payment method')" :value="$selling->paymentMethod?->name ?? '—'" />
          <x-ui.detail :label="__('Sales channel')" :value="$selling->channel?->label() ?? __('Direct sale')" />
          @if ($selling->customer_number)
            <x-ui.detail :label="__('Customer number')" :value="$selling->customer_number" />
          @endif
          @if ($selling->fee > 0)
            <x-ui.detail :label="__('Platform fee')"><x-ui.money :amount="-$selling->fee" /></x-ui.detail>
          @endif
          <x-ui.detail :label="__('Voucher')" :value="$selling->voucher ?? 'N/A'" />
        </dl>
      </x-ui.card>

      <x-ui.card :title="__('Member details')" :padding="false" data-test="selling-member">
        <dl class="divide-y divide-pos-border">
          <x-ui.detail :label="__('Name')" :value="$member?->name ?? 'N/A'" />
          @if ($member)
            <x-ui.detail :label="__('Code')" :value="$member->code ?? 'N/A'" />
            <x-ui.detail :label="__('Joined date')"
              :value="$member->joined_date ? \Illuminate\Support\Carbon::parse($member->joined_date)->setTimezone($timezone)->format('d F Y H:i') : 'N/A'" />
            <x-ui.detail :label="__('Identity type')" :value="$member->identity_type ?? 'N/A'" />
            <x-ui.detail :label="__('Identity number')" :value="$member->identity_number ?? 'N/A'" />
            <x-ui.detail :label="__('Contact')" :value="$member->email ?? 'N/A'" />
            <x-ui.detail :label="__('Address')" :value="$member->address ?? 'N/A'" />
          @endif
        </dl>
      </x-ui.card>

      @if ($this->canPrintReceipt() || $this->canPrintInvoice())
        <x-ui.detail-actions>
          @if ($this->canPrintReceipt())
            <x-ui.button icon="heroicon-m-printer"
              x-on:click="appPosPrint('receipt', {{ $selling->id }})" data-test="selling-print-receipt">{{ __('Print receipt') }}</x-ui.button>
          @endif
          @if ($this->canPrintInvoice())
            <x-ui.button :variant="$this->canPrintReceipt() ? 'secondary' : 'primary'" icon="heroicon-m-document-text"
              @click="const area = document.getElementById('pos-print-area'); const kept = area ? area.innerHTML : ''; if (area) area.innerHTML = ''; window.print(); if (area) area.innerHTML = kept"
              data-test="selling-print-invoice">{{ __('Print invoice') }}</x-ui.button>
          @endif
        </x-ui.detail-actions>
      @endif

      <x-ui.detail-section :title="__('Items')" data-test="selling-items">
        <x-ui.list inset>
          @foreach ($selling->sellingDetails as $detail)
            <x-ui.list-item wire:key="detail-{{ $detail->id }}" data-test="selling-item-{{ $detail->id }}"
              :title="$detail->product?->name ?? __('Deleted product')"
              :subtitle="price_format((float) $detail->price_per_unit) . ' × ' . $detail->qty"
              :meta="price_format((float) $detail->total_price)">
              @if ($detail->note || $detail->discount_price > 0 || $showCost)
                <div class="mt-1 space-y-0.5 text-xs text-pos-muted">
                  @if ($detail->note)
                    <p>{{ $detail->note }}</p>
                  @endif
                  @if ($detail->discount_price > 0)
                    <p>{{ __('Discount') }}: <x-ui.money :amount="$detail->discount_price" /></p>
                  @endif
                  @if ($showCost)
                    <p data-test="selling-item-cost">{{ __('Cost') }}: <x-ui.initial-price :amount="$detail->cost" :locked="$locked" /></p>
                  @endif
                </div>
              @endif
            </x-ui.list-item>
          @endforeach
        </x-ui.list>

        <x-ui.card :padding="false" data-test="selling-totals">
          <dl class="divide-y divide-pos-border">
            <x-ui.detail :label="__('Subtotal')"><x-ui.money :amount="$selling->total_price" /></x-ui.detail>
            <x-ui.detail :label="__('Discount')"><x-ui.money :amount="(float) $selling->total_discount_per_item + (float) $selling->discount_price" /></x-ui.detail>
            <x-ui.detail :label="__('Tax')" :value="($selling->tax ?? 0) . '%'" />
            <x-ui.detail :label="__('Tax price')"><x-ui.money :amount="$selling->tax_price" /></x-ui.detail>
            <x-ui.detail :label="__('Total')" class="font-semibold"><x-ui.money :amount="$selling->grand_total_price" /></x-ui.detail>
            <x-ui.detail :label="__('Payed money')"><x-ui.money :amount="$selling->payed_money" /></x-ui.detail>
            <x-ui.detail :label="__('Money changes')"><x-ui.money :amount="$selling->money_changes" /></x-ui.detail>
            @if ($selling->fee > 0)
              <x-ui.detail :label="__('Platform fee')"><x-ui.money :amount="-$selling->fee" /></x-ui.detail>
              <x-ui.detail :label="__('Net received')"><x-ui.money :amount="$selling->net_total_price" /></x-ui.detail>
            @endif
            @if ($showCost)
              <x-ui.detail :label="__('Total cost')" data-test="selling-total-cost"><x-ui.initial-price :amount="$selling->total_cost" :locked="$locked" unlock /></x-ui.detail>
            @endif
          </dl>
        </x-ui.card>
      </x-ui.detail-section>
    </div>
  </x-ui.page>

  @if ($this->canPrintReceipt())
    @include('livewire.app.pos.partials.print')
  @endif

  @if ($locked)
    @include('livewire.app.partials.unlock-initial-price')
  @endif
</div>
