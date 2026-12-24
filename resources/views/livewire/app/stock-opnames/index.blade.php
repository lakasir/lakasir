<div>
  <x-ui.top-bar :title="__('Stock opname')" :back="route('app.more')" />

  <x-ui.page>
    <div class="grid grid-cols-3 gap-2">
      <x-ui.stat :label="__('Approved')" :value="$this->overview['approved']" />
      <x-ui.stat :label="__('Reviewing')" :value="$this->overview['reviewing']" />
      <x-ui.stat :label="__('Pending')" :value="$this->overview['pending']" />
    </div>

    <x-ui.search-bar wire:model.live.debounce.400ms="search" :placeholder="__('Search number')">
      <x-slot:actions>
        <x-ui.icon-button icon="heroicon-m-funnel" :label="__('Filter')" @click="sheet = 'stock-opname-filters'"
          data-test="stock-opname-filter" />
      </x-slot:actions>
    </x-ui.search-bar>

    <x-ui.tabs wire:model.live="filters.status" :options="['' => __('All')] + $this->statuses()" />

    @if (filled($filters['start_date'] ?? null) && filled($filters['end_date'] ?? null))
      <x-ui.chip-group>
        <x-ui.chip active removable wire:click="$set('filters.start_date', null)">
          {{ \Illuminate\Support\Carbon::parse($filters['start_date'])->toFormattedDateString() }} s/d
          {{ \Illuminate\Support\Carbon::parse($filters['end_date'])->toFormattedDateString() }}
        </x-ui.chip>
      </x-ui.chip-group>
    @endif
  </x-ui.page>

  <div wire:loading.delay wire:target="search,filters,applyFilterDraft"><x-ui.skeleton variant="list" :count="4" /></div>

  <div wire:loading.remove wire:target="search,filters,applyFilterDraft">
    @if ($this->rows->isEmpty())
      <x-ui.empty-state icon="heroicon-o-circle-stack"
        :title="$this->hasActiveFilters() ? __('Nothing matches your search') : __('No stock opname yet')">
        @if ($this->hasActiveFilters())
          <x-ui.button variant="secondary" wire:click="resetList">{{ __('Clear search') }}</x-ui.button>
        @endif
      </x-ui.empty-state>
    @else
      <x-ui.list>
        @foreach ($this->rows as $stockOpname)
          <x-ui.list-item wire:key="stock-opname-{{ $stockOpname->id }}" :title="$stockOpname->number"
            :subtitle="collect([
                $stockOpname->date ? \Illuminate\Support\Carbon::parse($stockOpname->date)->translatedFormat('d M Y') : null,
                __('Item amounts') . ': ' . $stockOpname->stock_opname_items_count,
                $stockOpname->approved_at
                    ? __('Approved') . ' ' . \Illuminate\Support\Carbon::parse($stockOpname->approved_at)->setTimezone($this->timezone())->translatedFormat('d M Y H:i')
                    : null,
            ])->filter()->implode(' · ')"
            :href="route('app.stock-opnames.show', ['record' => $stockOpname->id])" icon="heroicon-o-circle-stack"
            data-test="stock-opname-row-{{ $stockOpname->id }}">
            <x-slot:trailing>
              @include('livewire.app.stock-opnames.partials.status-badge', ['status' => $stockOpname->status])
            </x-slot:trailing>
          </x-ui.list-item>
        @endforeach
      </x-ui.list>
      <x-ui.infinite-scroll :has-more="$this->hasMore" />
    @endif
  </div>

  @if ($this->allows('create stock opname'))
    <x-ui.fab :label="__('New stock opname')" :href="route('app.stock-opnames.create')" />
  @endif

  <x-ui.filter-sheet name="stock-opname-filters" reset="resetList">
    <x-ui.select wire:model="filterDraft.status" :label="__('Status')" :options="$this->statuses()" :placeholder="__('All')" />
    <x-ui.date-input wire:model="filterDraft.start_date" :label="__('Start date')" />
    <x-ui.date-input wire:model="filterDraft.end_date" :label="__('End date')" />
  </x-ui.filter-sheet>
</div>
