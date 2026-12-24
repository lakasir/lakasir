<div>
  <x-ui.top-bar :title="$this->method->name" :back="route('app.payment-methods.index')">
    <x-slot:actions>
      @if ($this->canEdit())
        <x-ui.icon-button icon="heroicon-m-pencil-square" :label="__('Edit')"
          :href="route('app.payment-methods.edit', ['record' => $recordId])" data-test="payment-method-edit" />
      @endif
    </x-slot:actions>
  </x-ui.top-bar>

  <x-ui.page>
    @if ($this->method->trashed())
      <x-ui.status-row>
        <x-ui.status-badge status="deleted" data-test="payment-method-status" />
      </x-ui.status-row>
    @endif

    <x-ui.card :padding="false">
      <dl class="divide-y divide-pos-border">
        <x-ui.detail :label="__('Name')" :value="$this->method->name" />
        <x-ui.detail :label="__('Sales channel')" :value="$this->method->channel?->label() ?? __('Every sale')" />
        <x-ui.detail :label="__('Type')" :value="implode(' · ', $this->flags()) ?: '—'" />
      </dl>
    </x-ui.card>

    @if ($this->method->is_qris && $this->method->qris_image_url)
      <x-ui.card class="flex justify-center">
        <img src="{{ $this->method->qris_image_url }}" alt="QRIS" class="max-h-64 w-auto" />
      </x-ui.card>
    @endif

    @if ($this->canSeeSellings())
      @include('livewire.app.partials.related-sellings', ['title' => __('Sales with this payment method'), 'test' => 'payment-method-sellings', 'withDiscount' => false])
    @endif

    @if ($this->canSeePurchasings())
      @php($purchasingSummary = $this->purchasingSummary)
      <x-ui.detail-section :title="__('Purchases with this payment method')" data-test="payment-method-purchasings">
        <div class="grid grid-cols-2 gap-2">
          <x-ui.stat :label="__('Purchases count')" :value="number_format($purchasingSummary['count'])" data-test="payment-method-purchasings-count" />
          <x-ui.stat :label="__('Total amount')" :value="$this->initialPriceText($purchasingSummary['total'])" data-test="payment-method-purchasings-total" />
        </div>
        @if ($this->purchasingRows->isEmpty())
          <x-ui.empty-state compact icon="heroicon-o-archive-box-arrow-down" :title="__('No purchases yet')" />
        @else
          <x-ui.list inset>
            @foreach ($this->purchasingRows->take($purchasingLimit) as $purchasing)
              <x-ui.list-item wire:key="related-purchasing-{{ $purchasing->id }}" data-test="related-purchasing-{{ $purchasing->id }}"
                :title="$purchasing->supplier?->name ?? '—'" :subtitle="$this->purchasingSubtitle($purchasing)"
                :meta="$this->initialPriceText($purchasing->total_initial_price)"
                :href="route('app.purchasings.show', ['record' => $purchasing->id])" icon="heroicon-o-archive-box-arrow-down">
                <x-slot:trailing>
                  <x-ui.status-badge :status="\App\Livewire\App\Support\StatusBadge::paid((bool) $purchasing->payment_status)" :icon="false" />
                </x-slot:trailing>
              </x-ui.list-item>
            @endforeach
          </x-ui.list>
          <x-ui.infinite-scroll :has-more="$this->purchasingRows->count() > $purchasingLimit" method="loadMorePurchasings" />
        @endif
        @if ($this->initialPriceLocked())
          <x-ui.button variant="secondary" block icon="heroicon-m-lock-closed" @click="$dispatch('app-open-sheet', { name: 'unlock-initial-price' })">{{ __('Show initial price') }}</x-ui.button>
        @endif
      </x-ui.detail-section>
    @endif

    @if ($this->canDeleteRecord())
      <x-ui.danger-zone data-test="payment-method-delete"
        wire:click="confirmDelete({{ $recordId }}, {{ \Illuminate\Support\Js::from($this->method->name) }})" />
    @endif
  </x-ui.page>

  @if ($this->canSeePurchasings())
    @include('livewire.app.partials.unlock-initial-price')
  @endif
</div>
