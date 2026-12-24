<div>
  <x-ui.top-bar :title="__('Vouchers')" :back="route('app.more')">
    <x-slot:actions>
      @if ($this->allows('delete voucher') && $this->canSelectRows())
        <x-ui.selection-toggle :active="$selecting" data-test="vouchers-select" />
      @endif
    </x-slot:actions>
  </x-ui.top-bar>

  <x-ui.page>
    <x-ui.search-bar wire:model.live.debounce.400ms="search" :placeholder="__('Search')">
      <x-slot:actions>
        <x-ui.icon-button icon="heroicon-m-funnel" :label="__('Filter')" @click="sheet = 'voucher-filters'"
          data-test="voucher-filter" />
      </x-slot:actions>
    </x-ui.search-bar>
    <x-ui.chip-group>
      <x-ui.chip :active="empty($filters['status'])" wire:click="$set('filters.status', null)">{{ __('All') }}</x-ui.chip>
      <x-ui.chip :active="($filters['status'] ?? null) === 'active'" wire:click="$set('filters.status', 'active')" data-test="chip-active">{{ __('Active') }}</x-ui.chip>
      <x-ui.chip :active="($filters['status'] ?? null) === 'expired'" wire:click="$set('filters.status', 'expired')" data-test="chip-expired">{{ __('Expired') }}</x-ui.chip>
    </x-ui.chip-group>

    <x-ui.filter-chips :chips="$this->filterChips()" />
  </x-ui.page>

  <div wire:loading.delay wire:target="search,filters,applyFilterDraft"><x-ui.skeleton variant="list" :count="4" /></div>

  <div wire:loading.remove wire:target="search,filters,applyFilterDraft">
    @if ($this->rows->isEmpty())
      <x-ui.empty-state icon="heroicon-o-receipt-percent"
        :title="$this->hasActiveFilters() ? __('Nothing matches your search') : __('No vouchers yet')">
        @if ($this->hasActiveFilters())
          <x-ui.button variant="secondary" wire:click="resetList">{{ __('Clear search') }}</x-ui.button>
        @endif
      </x-ui.empty-state>
    @else
      <x-ui.list>
        @foreach ($this->rows as $voucher)
          <x-ui.list-item wire:key="voucher-{{ $voucher->id }}" data-test="voucher-{{ $voucher->id }}" :title="$voucher->name"
            :subtitle="$this->period($voucher)" :meta="$this->nominal($voucher)"
            :href="route('app.vouchers.show', ['record' => $voucher->id])"
            :selectable="$selecting" :selected="$this->isSelected($voucher->id)" :value="$voucher->id">
            <x-slot:trailing>
              @if ($this->isExpired($voucher))
                <x-ui.badge color="danger">{{ __('Expired') }}</x-ui.badge>
              @else
                <x-ui.badge color="success">{{ __('Active') }}</x-ui.badge>
              @endif
            </x-slot:trailing>
            @if ($this->allows('delete voucher'))
              <x-slot:actions>
                <x-ui.icon-button icon="heroicon-m-trash" variant="danger" size="sm" :label="__('Delete')"
                  wire:click="confirmDelete({{ $voucher->id }}, {{ \Illuminate\Support\Js::from($voucher->name) }})" />
              </x-slot:actions>
            @endif
          </x-ui.list-item>
        @endforeach
      </x-ui.list>
      <x-ui.infinite-scroll :has-more="$this->hasMore" />
    @endif
  </div>

  @if ($selecting)
    <x-ui.selection-bar :count="count($selected)" />
  @elseif ($this->allows('create voucher'))
    <x-ui.fab :label="__('New voucher')" :href="route('app.vouchers.create')" />
  @endif

  <x-ui.filter-sheet name="voucher-filters">
    <x-ui.select wire:model="filterDraft.type" :label="__('Type')" :options="$this->types" :placeholder="__('All')"
      data-test="voucher-filter-type" />
    <x-ui.select wire:model="filterDraft.active" :label="__('Active')" :options="$this->yesNoOptions()" :placeholder="__('All')"
      :hint="__('Started and not expired today')" data-test="voucher-filter-active" />
    <x-ui.select wire:model="filterDraft.expired" :label="__('Expired')" :options="$this->yesNoOptions()" :placeholder="__('All')"
      data-test="voucher-filter-expired" />
    <x-ui.date-input wire:model="filterDraft.period_from" :label="__('Starts from')" />
    <x-ui.date-input wire:model="filterDraft.period_until" :label="__('Expires until')" />
  </x-ui.filter-sheet>
</div>
