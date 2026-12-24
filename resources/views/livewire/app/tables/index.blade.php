<div>
  <x-ui.top-bar :title="__('Tables')" :back="route('app.more')" />

  <x-ui.page>
    <x-ui.search-bar wire:model.live.debounce.400ms="search" :placeholder="__('Search')" />
  </x-ui.page>

  <div wire:loading.delay wire:target="search,filters"><x-ui.skeleton variant="list" :count="4" /></div>

  <div wire:loading.remove wire:target="search,filters">
    @if ($this->rows->isEmpty())
      <x-ui.empty-state icon="heroicon-o-table-cells"
        :title="$this->hasActiveFilters() ? __('Nothing matches your search') : __('No tables yet')">
        @if ($this->hasActiveFilters())
          <x-ui.button variant="secondary" wire:click="resetList">{{ __('Clear search') }}</x-ui.button>
        @endif
      </x-ui.empty-state>
    @else
      <x-ui.list>
        @foreach ($this->rows as $table)
          <x-ui.list-item wire:key="table-{{ $table->id }}" data-test="table-{{ $table->id }}" :title="(string) $table->number"
            icon="heroicon-o-table-cells"
            :href="$this->allows('update table') ? route('app.tables.edit', ['record' => $table->id]) : null" />
        @endforeach
      </x-ui.list>
      <x-ui.infinite-scroll :has-more="$this->hasMore" />
    @endif
  </div>

  @if ($this->allows('create table'))
    <x-ui.fab :label="__('New table')" :href="route('app.tables.create')" />
  @endif
</div>
