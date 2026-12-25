@php
  $stats = $this->stats;
  $presenter = \App\Livewire\App\Purchasings\PurchasingPresenter::class;
  $number = \Illuminate\Support\Number::class;
@endphp
<div>
  <x-ui.top-bar :title="__('Receivables')" :back="route('app.more')" />

  <x-ui.page>
    <section class="grid grid-cols-2 gap-2 pos:grid-cols-3" data-test="receivable-stats">
      <x-ui.stat :label="__('Total receivable')" :value="$number::abbreviate($stats['total'])" />
      <x-ui.stat :label="__('Total rest receivable')" :value="$number::abbreviate($stats['rest'])" />
      <x-ui.stat class="col-span-2 pos:col-span-1" :label="__('Member')" :value="number_format($stats['members'])" />
    </section>

    <x-ui.search-bar wire:model.live.debounce.400ms="search" :placeholder="__('Search')">
      <x-slot:actions>
        <x-ui.icon-button icon="heroicon-m-funnel" :label="__('Filter')" @click="sheet = 'receivable-filters'"
          data-test="receivable-filter" />
      </x-slot:actions>
    </x-ui.search-bar>

    <x-ui.tabs wire:model.live="filters.status"
      :options="[
          '' => __('All'),
          'unpaid' => __('Unpaid'),
          'paid' => __('Paid off'),
      ]" />

    <x-ui.filter-chips :chips="$this->filterChips()" />
  </x-ui.page>

  <div wire:loading.delay wire:target="search,filters,applyFilterDraft"><x-ui.skeleton variant="list" :count="4" /></div>

  <div wire:loading.remove wire:target="search,filters,applyFilterDraft">
    @if ($this->rows->isEmpty())
      <x-ui.empty-state icon="heroicon-o-calendar"
        :title="$this->hasActiveFilters() ? __('Nothing matches your search') : __('No receivables yet')">
        @if ($this->hasActiveFilters())
          <x-ui.button variant="secondary" wire:click="resetList">{{ __('Clear search') }}</x-ui.button>
        @endif
      </x-ui.empty-state>
    @else
      <x-ui.list>
        @foreach ($this->rows as $receivable)
          <x-ui.list-item wire:key="receivable-{{ $receivable->id }}" data-test="receivable-{{ $receivable->id }}"
            :title="$receivable->member?->name ?? '—'"
            :subtitle="'#' . ($receivable->selling?->code ?? '—') . ' · ' . __('Due date') . ' ' . $presenter::date($receivable->due_date)"
            :meta="price_format((float) $receivable->rest_receivable)"
            :href="route('app.receivables.show', ['record' => $receivable->id])" avatar>
            <x-slot:trailing>
              <x-ui.badge :color="$receivable->status ? 'success' : 'danger'">{{ $receivable->status ? __('Paid off') : __('Unpaid') }}</x-ui.badge>
            </x-slot:trailing>
            <span class="mt-0.5 block truncate text-xs text-pos-muted">
              {{ __('Total') }} {{ price_format((float) $receivable->total_receivable) }}@if ($receivable->last_billing_date) · {{ __('Last billing date') }} {{ $presenter::date($receivable->last_billing_date) }}@endif
            </span>
          </x-ui.list-item>
        @endforeach
      </x-ui.list>
      <x-ui.infinite-scroll :has-more="$this->hasMore" />
    @endif
  </div>

  <x-ui.filter-sheet name="receivable-filters">
    <x-ui.select wire:model="filterDraft.status" :label="__('Status')"
      :options="['unpaid' => __('Unpaid'), 'paid' => __('Paid off')]" :placeholder="__('All')" />
    <x-ui.select wire:model="filterDraft.member_id" :label="__('Member')" :options="$this->members" :placeholder="__('All')"
      data-test="receivable-filter-member" />
    <x-ui.date-input wire:model="filterDraft.due_from" :label="__('Due from')" />
    <x-ui.date-input wire:model="filterDraft.due_until" :label="__('Due until')" />
  </x-ui.filter-sheet>
</div>
