<div>
  <x-ui.top-bar :title="__('Members')" :back="route('app.more')">
    <x-slot:actions>
      @if ($this->allows('delete member') && $this->canSelectRows())
        <x-ui.selection-toggle :active="$selecting" data-test="members-select" />
      @endif
    </x-slot:actions>
  </x-ui.top-bar>

  <x-ui.page>
    <x-ui.search-bar wire:model.live.debounce.400ms="search" :placeholder="__('Search')" />
  </x-ui.page>

  <div wire:loading.delay wire:target="search,filters"><x-ui.skeleton variant="list" :count="4" /></div>

  <div wire:loading.remove wire:target="search,filters">
    @if ($this->rows->isEmpty())
      <x-ui.empty-state icon="heroicon-o-user-group"
        :title="$this->hasActiveFilters() ? __('Nothing matches your search') : __('No members yet')">
        @if ($this->hasActiveFilters())
          <x-ui.button variant="secondary" wire:click="resetList">{{ __('Clear search') }}</x-ui.button>
        @endif
      </x-ui.empty-state>
    @else
      <x-ui.list>
        @foreach ($this->rows as $member)
          <x-ui.list-item wire:key="member-{{ $member->id }}" data-test="member-{{ $member->id }}" :title="$member->name"
            :subtitle="collect([
                $member->code,
                $member->email,
                $member->identity_number,
            ])->filter()->implode(' · ')"
            :href="route('app.members.show', ['record' => $member->id])" avatar :selectable="$selecting"
            :selected="$this->isSelected($member->id)" :value="$member->id" />
        @endforeach
      </x-ui.list>
      <x-ui.infinite-scroll :has-more="$this->hasMore" />
    @endif
  </div>

  @if ($selecting)
    <x-ui.selection-bar :count="count($selected)" />
  @elseif ($this->allows('create member'))
    <x-ui.fab :label="__('New member')" :href="route('app.members.create')" />
  @endif
</div>
