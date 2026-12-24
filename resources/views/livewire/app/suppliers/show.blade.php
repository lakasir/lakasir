@php
  $supplier = $this->supplier;
  $presenter = \App\Livewire\App\Purchasings\PurchasingPresenter::class;
@endphp
<div>
  <x-ui.top-bar :title="$supplier->name" :back="route('app.suppliers.index')">
    <x-slot:actions>
      @if ($this->allows('update supplier'))
        <x-ui.icon-button icon="heroicon-m-pencil-square" :label="__('Edit')"
          :href="route('app.suppliers.edit', ['record' => $recordId])" data-test="supplier-edit" />
      @endif
    </x-slot:actions>
  </x-ui.top-bar>

  <x-ui.page>
    <x-ui.card :padding="false">
      <dl class="divide-y divide-pos-border">
        <x-ui.detail :label="__('Name')" :value="$supplier->name" />
        <x-ui.detail :label="__('Phone number')" :value="$supplier->phone_number ?: '—'" />
        <x-ui.detail :label="__('Contact name')" :value="$supplier->contact_name ?: '—'" />
        <x-ui.detail :label="__('Email')" :value="$supplier->email ?: '—'" />
        <x-ui.detail :label="__('Address')" :value="$supplier->address ?: '—'" />
        <x-ui.detail :label="__('City')" :value="$supplier->city ?: '—'" />
        <x-ui.detail :label="__('Country')" :value="$supplier->country ?: '—'" />
        <x-ui.detail :label="__('Postal code')" :value="$supplier->postal_code ?: '—'" />
      </dl>
    </x-ui.card>

    @if ($this->canSeePurchasings())
      <x-ui.detail-section :title="__('Purchasing History')" data-test="supplier-purchasings">
        @if ($this->purchasings->isEmpty())
          <x-ui.empty-state compact icon="heroicon-o-archive-box-arrow-down" :title="__('No purchases from this supplier yet.')" />
        @else
          <x-ui.list inset>
            @foreach ($this->purchasings->take($historyLimit) as $purchasing)
              <x-ui.list-item wire:key="purchasing-{{ $purchasing->id }}" :title="'#' . $purchasing->number"
                :subtitle="$presenter::date($purchasing->date) . ' · ' . __('Due date') . ' ' . $presenter::date($purchasing->due_date)"
                :meta="$this->initialPriceText($purchasing->total_initial_price)"
                :href="$this->canOpenPurchasing() ? route('app.purchasings.show', ['record' => $purchasing->id]) : null">
                <x-slot:trailing>
                  <span class="flex gap-1">
                    <x-ui.status-badge :status="\App\Livewire\App\Support\StatusBadge::paid((bool) $purchasing->payment_status)" :icon="false" />
                    <x-ui.status-badge :status="$purchasing->status" :icon="false" />
                  </span>
                </x-slot:trailing>
              </x-ui.list-item>
            @endforeach
          </x-ui.list>
          @if ($this->purchasings->count() > $historyLimit)
            <x-ui.button variant="secondary" block wire:click="loadMoreHistory" loading>{{ __('Load more') }}</x-ui.button>
          @endif
        @endif
      </x-ui.detail-section>
    @endif

    @if ($this->allows('delete supplier'))
      <x-ui.danger-zone data-test="supplier-delete"
        wire:click="confirmDelete({{ $recordId }}, {{ \Illuminate\Support\Js::from($supplier->name) }})" />
    @endif
  </x-ui.page>
</div>
