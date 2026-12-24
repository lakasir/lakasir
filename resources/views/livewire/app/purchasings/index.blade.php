@php
  $presenter = \App\Livewire\App\Purchasings\PurchasingPresenter::class;
  $stats = $this->stats;
@endphp
<div>
  <x-ui.top-bar :title="__('Purchasing')" :back="route('app.more')" />

  <x-ui.page>
    <section class="grid grid-cols-3 gap-2" data-test="purchasing-stats">
      <x-ui.stat :label="__('Approved')" :value="number_format($stats['approved'])" />
      <x-ui.stat :label="__('Reviewing')" :value="number_format($stats['reviewing'])" />
      <x-ui.stat :label="__('Pending')" :value="number_format($stats['pending'])" />
    </section>

    <x-ui.search-bar wire:model.live.debounce.400ms="search" :placeholder="__('Search')">
      <x-slot:actions>
        <x-ui.icon-button icon="heroicon-m-funnel" :label="__('Filter')" @click="sheet = 'filters'"
          data-test="purchasing-filter" />
      </x-slot:actions>
    </x-ui.search-bar>

    <x-ui.tabs wire:model.live="filters.status" :options="['' => __('All')] + $presenter::statusOptions()" />

    <x-ui.filter-chips :chips="$this->filterChips()" />
  </x-ui.page>

  <div wire:loading.delay wire:target="search,filters,applyFilterDraft"><x-ui.skeleton variant="list" :count="4" /></div>

  <div wire:loading.remove wire:target="search,filters,applyFilterDraft">
    @if ($this->rows->isEmpty())
      <x-ui.empty-state icon="heroicon-o-archive-box-arrow-down"
        :title="$this->hasActiveFilters() ? __('Nothing matches your search') : __('No purchases yet')">
        @if ($this->hasActiveFilters())
          <x-ui.button variant="secondary" wire:click="resetList">{{ __('Clear search') }}</x-ui.button>
        @endif
      </x-ui.empty-state>
    @else
      <x-ui.list>
        @foreach ($this->rows as $purchasing)
          <x-ui.list-item wire:key="purchasing-{{ $purchasing->id }}" data-test="purchasing-{{ $purchasing->id }}"
            :title="$purchasing->supplier?->name ?? '—'"
            :subtitle="'#' . $purchasing->number . ' · ' . $presenter::date($purchasing->date) . ' · ' . trans_choice(':count item|:count items', $purchasing->stocks_count, ['count' => $purchasing->stocks_count])"
            :meta="$this->initialPriceText($purchasing->total_initial_price)"
            :href="route('app.purchasings.show', ['record' => $purchasing->id])" icon="heroicon-o-archive-box-arrow-down">
            <x-slot:trailing>
              <span class="flex gap-1">
                <x-ui.badge :color="$presenter::paymentColor((bool) $purchasing->payment_status)">{{ $presenter::paymentLabel((bool) $purchasing->payment_status) }}</x-ui.badge>
                <x-ui.badge :color="$presenter::statusColor($purchasing->status)">{{ $presenter::statusLabel($purchasing->status) }}</x-ui.badge>
              </span>
            </x-slot:trailing>
            @if ($purchasing->paymentMethod || $purchasing->approved_at)
              <span class="mt-0.5 block truncate text-xs text-pos-muted">
                {{ $purchasing->paymentMethod?->name ?? '—' }}@if ($purchasing->approved_at) · {{ __('Approved at') }} {{ $presenter::dateTime($purchasing->approved_at) }}@endif
              </span>
            @endif
          </x-ui.list-item>
        @endforeach
      </x-ui.list>
      <x-ui.infinite-scroll :has-more="$this->hasMore" />
    @endif
  </div>

  <x-ui.filter-sheet name="filters">
    <x-ui.date-input wire:model="filterDraft.start_date" :label="__('Start date')" />
    <x-ui.date-input wire:model="filterDraft.end_date" :label="__('End date')" />
    <x-ui.select wire:model="filterDraft.payment_status" :label="__('Payment status')" :options="$this->paymentStatuses()"
      :placeholder="__('All')" data-test="purchasing-filter-payment-status" />
    <x-ui.select wire:model="filterDraft.supplier_id" :label="__('Supplier')" :options="$this->suppliers"
      :placeholder="__('All')" data-test="purchasing-filter-supplier" />
    <x-ui.select wire:model="filterDraft.payment_method_id" :label="__('Payment method')" :options="$this->paymentMethods"
      :placeholder="__('All')" data-test="purchasing-filter-payment-method" />
  </x-ui.filter-sheet>

  @if ($this->allows('create purchasing'))
    <x-ui.fab :label="__('New purchasing')" :href="route('app.purchasings.create')" />
  @endif
</div>
