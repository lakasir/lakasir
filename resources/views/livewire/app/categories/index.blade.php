<div>
  <x-ui.top-bar :title="__('Categories')" :back="route('app.more')">
    <x-slot:actions>
      @if ($this->allows('delete category') && $this->canSelectRows())
        <x-ui.selection-toggle :active="$selecting" data-test="categories-select" />
      @endif
    </x-slot:actions>
  </x-ui.top-bar>

  <x-ui.page>
    <x-ui.search-bar wire:model.live.debounce.400ms="search" :placeholder="__('Search')" />
  </x-ui.page>

  <div wire:loading.delay wire:target="search"><x-ui.skeleton variant="list" :count="4" /></div>

  <div wire:loading.remove wire:target="search">
    @if ($this->rows->isEmpty())
      <x-ui.empty-state icon="heroicon-o-rectangle-stack"
        :title="$this->hasActiveFilters() ? __('Nothing matches your search') : __('No categories yet')">
        @if ($this->hasActiveFilters())
          <x-ui.button variant="secondary" wire:click="resetList">{{ __('Clear search') }}</x-ui.button>
        @elseif ($this->allows('create category'))
          <x-ui.button :href="route('app.categories.create')">{{ __('New category') }}</x-ui.button>
        @endif
      </x-ui.empty-state>
    @else
      <x-ui.list>
        @foreach ($this->rows as $category)
          @php
            $sold = $category->soldCount();
          @endphp
          <x-ui.list-item wire:key="category-{{ $category->id }}" :title="$category->name" :subtitle="'#' . $category->id"
            :href="$this->allows('update category') ? route('app.categories.edit', ['record' => $category->id]) : null" avatar
            :selectable="$selecting" :selected="$this->isSelected($category->id)" :value="$category->id"
            data-test="category-row-{{ $category->id }}">
            <x-slot:trailing>
              <x-ui.badge :color="$sold > 0 ? 'warning' : 'gray'">{{ __('Sold') }}: {{ $sold }}</x-ui.badge>
            </x-slot:trailing>
          </x-ui.list-item>
        @endforeach
      </x-ui.list>
      <x-ui.infinite-scroll :has-more="$this->hasMore" />
    @endif
  </div>

  @if ($selecting)
    <x-ui.selection-bar :count="count($selected)" />
  @elseif ($this->allows('create category'))
    <x-ui.fab :label="__('New category')" :href="route('app.categories.create')" />
  @endif
</div>
