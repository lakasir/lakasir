@php
  $timezone = \App\Models\Tenants\Profile::get()->timezone ?? config('app.timezone');
  $users = $this->users;
  $summaries = $this->summaries;
@endphp
<div>
  <x-ui.top-bar :title="__('Cash Drawer History')" :back="route('app.more')">
    <x-slot:actions>
      <x-ui.icon-button icon="heroicon-m-funnel" :label="__('Filter')" @click="sheet = 'drawer-filters'" data-test="drawers-filter-button" />
    </x-slot:actions>
  </x-ui.top-bar>

  <x-ui.page>
    @php $stillOpen = in_array($filters['open'] ?? null, [true, '1', 1], true); @endphp
    <x-ui.chip-group data-test="drawers-chips">
      <x-ui.chip :active="blank($filters['open'] ?? null)" wire:click="$set('filters.open', null)">{{ __('All') }}</x-ui.chip>
      <x-ui.chip :active="$stillOpen" wire:click="$set('filters.open', '1')" data-test="drawers-open-chip">{{ __('Still open') }}</x-ui.chip>
    </x-ui.chip-group>

    <x-ui.filter-chips :chips="$this->filterChips()" />
  </x-ui.page>

  <div wire:loading.delay wire:target="filters,applyFilterDraft,clearFilter,resetFilters,resetList"><x-ui.skeleton variant="list" :count="4" /></div>

  <div wire:loading.remove wire:target="filters,applyFilterDraft,clearFilter,resetFilters,resetList">
    @if ($this->rows->isEmpty())
      <x-ui.empty-state icon="heroicon-o-inbox-stack"
        :title="$this->hasActiveFilters() ? __('Nothing matches your search') : __('No shifts yet')">
        @if ($this->hasActiveFilters())
          <x-ui.button variant="secondary" wire:click="resetList">{{ __('Clear search') }}</x-ui.button>
        @endif
      </x-ui.empty-state>
    @else
      <x-ui.list>
        @foreach ($this->rows as $drawer)
          @php
            $summary = $summaries[$drawer->id] ?? null;
            $difference = $summary['difference'] ?? null;
          @endphp
          <x-ui.list-item wire:key="drawer-{{ $drawer->id }}" data-test="drawer-row-{{ $drawer->id }}"
            :title="'#' . $drawer->id . ' · ' . ($drawer->openedBy?->name ?? '—')"
            :subtitle="$drawer->created_at?->setTimezone($timezone)->format('d M Y H:i') . ' → ' . ($drawer->closed_at ? $drawer->closed_at->setTimezone($timezone)->format('d M Y H:i') : __('Still open'))"
            :meta="price_format((float) ($summary['expected_cash'] ?? 0))"
            :href="route('app.cash-drawers.show', ['record' => $drawer->id])">
            <x-slot:trailing>
              <span class="flex flex-wrap items-center justify-end gap-1">
                <x-ui.badge color="gray">{{ trans_choice(':count sale|:count sales', $summary['sales_count'] ?? 0, ['count' => $summary['sales_count'] ?? 0]) }}</x-ui.badge>
                @if ($difference === null)
                  <x-ui.badge color="warning">{{ __('Still open') }}</x-ui.badge>
                @else
                  <x-ui.badge :color="$difference < 0 ? 'danger' : 'success'">{{ ($difference > 0 ? '+' : '') . price_format((float) $difference) }}</x-ui.badge>
                @endif
              </span>
            </x-slot:trailing>
          </x-ui.list-item>
        @endforeach
      </x-ui.list>
      <x-ui.infinite-scroll :has-more="$this->hasMore" />
    @endif
  </div>

  <x-ui.filter-sheet name="drawer-filters">
    <x-ui.select wire:model="filterDraft.opened_by" :label="__('Opened by')" :options="$users" :placeholder="__('All')" />
    <x-ui.select wire:model="filterDraft.open" :label="__('Still open')" :options="$this->yesNoOptions()" :placeholder="__('All')"
      data-test="drawers-filter-open" />
    <x-ui.date-input wire:model="filterDraft.from" :label="__('From')" />
    <x-ui.date-input wire:model="filterDraft.until" :label="__('Until')" />
  </x-ui.filter-sheet>
</div>
