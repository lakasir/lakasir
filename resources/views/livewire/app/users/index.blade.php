<div>
  <x-ui.top-bar :title="__('Users')" :back="route('app.more')">
    <x-slot:actions>
      @if ($this->allows('delete user') && $this->canSelectRows())
        <x-ui.selection-toggle :active="$selecting" data-test="users-select" />
      @endif
    </x-slot:actions>
  </x-ui.top-bar>

  <x-ui.page>
    <x-ui.search-bar wire:model.live.debounce.400ms="search" :placeholder="__('Search')" />
  </x-ui.page>
  <x-ui.tabs wire:model.live="filters.trashed"
    :options="[
        '' => __('Active'),
        'with' => __('With deleted'),
        'only' => __('Only deleted'),
    ]" />

  <div wire:loading.delay wire:target="search,filters"><x-ui.skeleton variant="list" :count="4" /></div>

  <div wire:loading.remove wire:target="search,filters">
    @if ($this->rows->isEmpty())
      <x-ui.empty-state icon="heroicon-o-users"
        :title="$this->hasActiveFilters() ? __('Nothing matches your search') : __('No users yet')">
        @if ($this->hasActiveFilters())
          <x-ui.button variant="secondary" wire:click="resetList">{{ __('Clear search') }}</x-ui.button>
        @endif
      </x-ui.empty-state>
    @else
      <x-ui.list>
        @foreach ($this->rows as $user)
          <x-ui.list-item wire:key="user-{{ $user->id }}" data-test="user-{{ $user->id }}" :title="$user->name ?: $user->email"
            :subtitle="collect([
                $user->email,
                $user->profile?->phone,
                $user->profile?->address,
            ])->filter()->implode(' · ')"
            :meta="$this->showsRoles() ? $user->roles->first()?->name : null"
            :href="$this->canEditRow($user) ? route('app.users.edit', ['record' => $user->id]) : null" avatar
            :selectable="$selecting && $this->canDeleteRow($user)" :selected="$this->isSelected($user->id)" :value="$user->id">
            <span class="mt-1 flex flex-wrap gap-1">
              @foreach ($user->companies as $company)
                <x-ui.badge color="gray">{{ $company->name }}</x-ui.badge>
              @endforeach
            </span>
            <x-slot:trailing>
              <span class="flex items-center gap-2">
                @if ($user->isOwner())
                  <x-ui.badge color="primary">{{ __('Owner') }}</x-ui.badge>
                @endif
                @if ($user->trashed())
                  <x-ui.badge color="danger">{{ __('Deleted') }}</x-ui.badge>
                @endif
              </span>
            </x-slot:trailing>
            @if ($this->canDeleteRow($user) || $this->canRestoreRow($user))
              <x-slot:actions>
                @if ($this->canDeleteRow($user))
                  <x-ui.icon-button icon="heroicon-m-trash" variant="danger" size="sm" :label="__('Delete')"
                    wire:click="confirmDelete({{ $user->id }}, {{ \Illuminate\Support\Js::from($user->name ?: $user->email) }})" />
                @endif
                @if ($this->canRestoreRow($user))
                  <x-ui.icon-button icon="heroicon-m-arrow-uturn-left" size="sm" :label="__('Restore')"
                    wire:click="restore({{ $user->id }})" data-test="restore-{{ $user->id }}" />
                @endif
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
  @elseif ($this->allows('create user'))
    <x-ui.fab :label="__('New user')" :href="route('app.users.create')" />
  @endif
</div>
