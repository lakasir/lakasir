@php
  $timezone = \App\Models\Tenants\Profile::get()->timezone ?? config('app.timezone');
  $overview = $this->overview;
  $revenue = $overview['revenue'];
  $trendWord = ['up' => __('increase'), 'down' => __('decrease'), 'flat' => __('sideway')];
  $cashiers = $this->cashiers;
  $totalRevenue = $this->totalRevenue;
@endphp
<div>
  <x-ui.top-bar :title="__('Selling History')" :back="route('app.more')" />

  <x-ui.page>
    @if ($revenue || $overview['sales'] !== null)
      <section class="grid grid-cols-2 gap-3 pos:grid-cols-3" data-test="sellings-overview">
        @if ($revenue)
          <x-ui.stat class="col-span-2 pos:col-span-1" :label="__('Today total revenue')"
            :value="\Illuminate\Support\Number::abbreviate($revenue['today'], maxPrecision: 1)"
            :description="$revenue['percentage'] . '% ' . $trendWord[$revenue['trend']]" :trend="$revenue['trend']"
            data-test="sellings-stat-revenue" />
        @endif
        @if ($overview['sales'] !== null)
          <x-ui.stat :label="__('Sales today')" :value="number_format($overview['sales'])" data-test="sellings-stat-sales" />
          <x-ui.stat :label="__('Discount today')"
            :value="\Illuminate\Support\Number::abbreviate($overview['discount'] ?? 0, maxPrecision: 1)"
            data-test="sellings-stat-discount" />
        @endif
      </section>
    @endif

    <x-ui.search-bar wire:model.live.debounce.400ms="search" :placeholder="__('Search code, cashier, customer number')">
      <x-slot:actions>
        <x-ui.icon-button icon="heroicon-m-funnel" :label="__('Filter')" @click="sheet = 'selling-filters'"
          data-test="sellings-filter-button" />
      </x-slot:actions>
    </x-ui.search-bar>

    <x-ui.filter-chips :chips="$this->filterChips()" data-test="sellings-active-filters" />

    @if ($totalRevenue !== null)
      <x-ui.card data-test="sellings-total-revenue">
        <p class="text-xs font-medium text-pos-muted">{{ __('Total revenue') }}</p>
        <p class="mt-1 text-xl font-semibold"><x-ui.money :amount="$totalRevenue" /></p>
      </x-ui.card>
    @endif
  </x-ui.page>

  <div wire:loading.delay wire:target="search,filters,applyFilterDraft,clearFilter,resetFilters,resetList"><x-ui.skeleton variant="list" :count="4" /></div>

  <div wire:loading.remove wire:target="search,filters,applyFilterDraft,clearFilter,resetFilters,resetList">
    @if ($this->rows->isEmpty())
      <x-ui.empty-state icon="heroicon-o-banknotes"
        :title="$this->hasActiveFilters() ? __('Nothing matches your search') : __('No sales yet')">
        @if ($this->hasActiveFilters())
          <x-ui.button variant="secondary" wire:click="resetList">{{ __('Clear search') }}</x-ui.button>
        @endif
      </x-ui.empty-state>
    @else
      <x-ui.list>
        @foreach ($this->rows as $selling)
          <x-ui.list-item wire:key="selling-{{ $selling->id }}" data-test="selling-row-{{ $selling->id }}"
            :title="$selling->code"
            :subtitle="\Illuminate\Support\Carbon::parse($selling->date)->setTimezone($timezone)->format('d M Y H:i') . ' · ' . ($selling->user?->name ?? '—')"
            :meta="price_format((float) $selling->grand_total_price)"
            :href="route('app.sellings.show', ['record' => $selling->id])">
            <x-slot:trailing>
              <span class="flex flex-wrap items-center justify-end gap-1">
                @if ($selling->member)
                  <x-ui.badge color="gray">{{ $selling->member->name }}</x-ui.badge>
                @endif
                <x-ui.badge :color="$selling->channel ? 'primary' : 'gray'">{{ $selling->channel?->label() ?? __('Direct sale') }}</x-ui.badge>
              </span>
            </x-slot:trailing>
          </x-ui.list-item>
        @endforeach
      </x-ui.list>
      <x-ui.infinite-scroll :has-more="$this->hasMore" />
    @endif
  </div>

  <x-ui.filter-sheet name="selling-filters">
    <x-ui.select wire:model="filterDraft.user_id" :label="__('Cashier')" :options="$cashiers" :placeholder="__('All')" />
    <x-ui.date-input wire:model="filterDraft.start_date" :label="__('Start date')" />
    <x-ui.date-input wire:model="filterDraft.end_date" :label="__('End date')" />
    <x-ui.select wire:model="filterDraft.channel" :label="__('Channel')" :options="$this->channels()" :placeholder="__('All')"
      data-test="sellings-filter-channel" />
    <x-ui.select wire:model="filterDraft.member_id" :label="__('Member')" :options="$this->members" :placeholder="__('All')"
      data-test="sellings-filter-member" />
    <x-ui.select wire:model="filterDraft.payment_method_id" :label="__('Payment method')" :options="$this->paymentMethods"
      :placeholder="__('All')" data-test="sellings-filter-payment-method" />
  </x-ui.filter-sheet>
</div>
