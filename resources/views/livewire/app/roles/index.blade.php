<div>
  <x-ui.top-bar :title="__('Roles')" :back="route('app.more')">
    <x-slot:actions>
      @if ($this->allows('delete role') && $this->canSelectRows())
        <x-ui.selection-toggle :active="$selecting" data-test="roles-select" />
      @endif
    </x-slot:actions>
  </x-ui.top-bar>

  <x-ui.page>
    <x-ui.search-bar wire:model.live.debounce.400ms="search" :placeholder="__('Search')" />
  </x-ui.page>

  <div wire:loading.delay wire:target="search,filters"><x-ui.skeleton variant="list" :count="4" /></div>

  <div wire:loading.remove wire:target="search,filters">
    @if ($this->rows->isEmpty())
      <x-ui.empty-state icon="heroicon-o-list-bullet"
        :title="$this->hasActiveFilters() ? __('Nothing matches your search') : __('No roles yet')">
        @if ($this->hasActiveFilters())
          <x-ui.button variant="secondary" wire:click="resetList">{{ __('Clear search') }}</x-ui.button>
        @endif
      </x-ui.empty-state>
    @else
      <x-ui.list>
        @foreach ($this->rows as $role)
          <x-ui.list-item wire:key="role-{{ $role->id }}" data-test="role-{{ $role->id }}" :title="$role->name" icon="heroicon-o-list-bullet"
            :href="\Illuminate\Support\Facades\Gate::allows('update', $role) ? route('app.roles.edit', ['record' => $role->id]) : null"
            :selectable="$selecting" :selected="$this->isSelected($role->id)" :value="$role->id">
            <x-slot:trailing>
              <x-ui.badge :color="$role->usersCount() > 0 ? 'warning' : 'gray'">{{ trans_choice(':count user|:count users', $role->usersCount(), ['count' => $role->usersCount()]) }}</x-ui.badge>
            </x-slot:trailing>
            @if (\Illuminate\Support\Facades\Gate::allows('delete', $role))
              <x-slot:actions>
                <x-ui.icon-button icon="heroicon-m-trash" variant="danger" size="sm" :label="__('Delete')"
                  wire:click="confirmDelete({{ $role->id }}, {{ \Illuminate\Support\Js::from($role->name) }})" />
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
  @elseif ($this->allows('create role'))
    <x-ui.fab :label="__('New role')" :href="route('app.roles.create')" />
  @endif
</div>
