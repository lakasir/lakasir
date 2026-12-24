<div>
  <x-ui.top-bar :title="__('Suppliers')" :back="route('app.more')">
    <x-slot:actions>
      @if ($this->allows('delete supplier') && $this->canSelectRows())
        <x-ui.selection-toggle :active="$selecting" data-test="suppliers-select" />
      @endif
    </x-slot:actions>
  </x-ui.top-bar>

  <x-ui.page>
    <x-ui.search-bar wire:model.live.debounce.400ms="search" :placeholder="__('Search')" />

    <x-ui.chip-group>
      <x-ui.chip :active="empty($filters['trashed'])" wire:click="$set('filters.trashed', null)" data-test="filter-active">{{ __('Active') }}</x-ui.chip>
      <x-ui.chip :active="($filters['trashed'] ?? null) === 'with'" wire:click="$set('filters.trashed', 'with')" data-test="filter-with-trashed">{{ __('With deleted') }}</x-ui.chip>
      <x-ui.chip :active="($filters['trashed'] ?? null) === 'only'" wire:click="$set('filters.trashed', 'only')" data-test="filter-only-trashed">{{ __('Only deleted') }}</x-ui.chip>
    </x-ui.chip-group>
  </x-ui.page>

  <div wire:loading.delay wire:target="search,filters"><x-ui.skeleton variant="list" :count="4" /></div>

  <div wire:loading.remove wire:target="search,filters">
    @if ($this->rows->isEmpty())
      <x-ui.empty-state icon="heroicon-o-queue-list"
        :title="$this->hasActiveFilters() ? __('Nothing matches your search') : __('No suppliers yet')">
        @if ($this->hasActiveFilters())
          <x-ui.button variant="secondary" wire:click="resetList">{{ __('Clear search') }}</x-ui.button>
        @endif
      </x-ui.empty-state>
    @else
      <x-ui.list>
        @foreach ($this->rows as $supplier)
          @if ($supplier->trashed())
            <x-ui.list-item wire:key="supplier-{{ $supplier->id }}" data-test="supplier-{{ $supplier->id }}" :title="$supplier->name"
              :subtitle="$supplier->phone_number" avatar>
              <x-slot:trailing>
                <x-ui.badge color="gray">{{ __('Deleted') }}</x-ui.badge>
              </x-slot:trailing>
              @if ($this->canRestore($supplier))
                <x-slot:actions>
                  <x-ui.button size="sm" variant="secondary" icon="heroicon-m-arrow-uturn-left"
                    wire:click="restore({{ $supplier->id }})" loading="restore">{{ __('Restore') }}</x-ui.button>
                </x-slot:actions>
              @endif
            </x-ui.list-item>
          @else
            <x-ui.list-item wire:key="supplier-{{ $supplier->id }}" data-test="supplier-{{ $supplier->id }}" :title="$supplier->name"
              :subtitle="$supplier->phone_number" :meta="trans_choice(':count purchase|:count purchases', $supplier->purchasings_count, ['count' => $supplier->purchasings_count])"
              :href="route('app.suppliers.show', ['record' => $supplier->id])" avatar :selectable="$selecting"
              :selected="$this->isSelected($supplier->id)" :value="$supplier->id" />
          @endif
        @endforeach
      </x-ui.list>
      <x-ui.infinite-scroll :has-more="$this->hasMore" />
    @endif
  </div>

  @if ($selecting)
    <x-ui.selection-bar :count="count($selected)" />
  @elseif ($this->allows('create supplier'))
    <x-ui.fab :label="__('New supplier')" :href="route('app.suppliers.create')" />
  @endif
</div>
