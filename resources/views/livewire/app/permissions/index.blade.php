<div>
  <x-ui.top-bar :title="__('Permissions')" :back="route('app.more')" />

  <x-ui.page>
    <x-ui.search-bar wire:model.live.debounce.400ms="search" :placeholder="__('Search')" />
  </x-ui.page>
  <x-ui.tabs wire:model.live="filters.guard" :options="[
      '' => __('All'),
      'web' => __('Web'),
      'sanctum' => __('Mobile app'),
  ]" />

  <div wire:loading.delay wire:target="search,filters"><x-ui.skeleton variant="list" :count="6" /></div>

  <div wire:loading.remove wire:target="search,filters">
    @if ($this->rows->isEmpty())
      <x-ui.empty-state icon="heroicon-o-key" :title="__('Nothing matches your search')">
        @if ($this->hasActiveFilters())
          <x-ui.button variant="secondary" wire:click="resetList">{{ __('Clear search') }}</x-ui.button>
        @endif
      </x-ui.empty-state>
    @else
      <x-ui.list>
        @foreach ($this->rows as $permission)
          <x-ui.list-item wire:key="permission-{{ $permission->id }}" :title="$permission->name">
            <x-slot:trailing>
              <x-ui.badge :color="$permission->guard_name === 'web' ? 'primary' : 'gray'">{{ $permission->guard_name === 'sanctum' ? __('Mobile app') : $permission->guard_name }}</x-ui.badge>
            </x-slot:trailing>
          </x-ui.list-item>
        @endforeach
      </x-ui.list>
      <x-ui.infinite-scroll :has-more="$this->hasMore" />
    @endif
  </div>
</div>
