<div>
  <x-ui.top-bar :title="__('Shops')" :back="route('app.more')">
    <x-slot:actions>
      <x-ui.icon-button icon="heroicon-m-arrows-right-left" :label="__('Switch shop')" :href="route('app.shops.switch')" />
    </x-slot:actions>
  </x-ui.top-bar>

  <x-ui.page>
    <x-ui.search-bar wire:model.live.debounce.400ms="search" :placeholder="__('Search')" />
  </x-ui.page>

  <div wire:loading.delay wire:target="search,filters"><x-ui.skeleton variant="list" :count="4" /></div>

  <div wire:loading.remove wire:target="search,filters">
    @if ($this->rows->isEmpty())
      <x-ui.empty-state icon="heroicon-o-building-storefront" :title="__('Nothing matches your search')">
        @if ($this->hasActiveFilters())
          <x-ui.button variant="secondary" wire:click="resetList">{{ __('Clear search') }}</x-ui.button>
        @endif
      </x-ui.empty-state>
    @else
      <x-ui.list>
        @foreach ($this->rows as $company)
          <x-ui.list-item wire:key="company-{{ $company->id }}" data-test="company-{{ $company->id }}" :title="$company->name"
            :subtitle="collect([
                $company->domain ?: '-',
                $company->trial_ends_at ? __('Trial ends :date', ['date' => $company->trial_ends_at->timezone(\App\Livewire\App\Support\LocalDay::timezone())->translatedFormat('d M Y H:i')]) : __('No trial'),
            ])->implode(' · ')"
            icon="heroicon-o-building-storefront" :href="\Illuminate\Support\Facades\Gate::allows('update', $company) ? route('app.companies.edit', ['record' => $company->id]) : null">
            <x-slot:trailing>
              <span class="flex items-center gap-2">
                @if ($company->isCurrent())
                  <x-ui.badge color="primary">{{ __('Current shop') }}</x-ui.badge>
                @endif
                <x-ui.badge :color="$company->enabled ? 'success' : 'gray'">{{ $company->enabled ? __('Enabled') : __('Disabled') }}</x-ui.badge>
              </span>
            </x-slot:trailing>
          </x-ui.list-item>
        @endforeach
      </x-ui.list>
      <x-ui.infinite-scroll :has-more="$this->hasMore" />
    @endif
  </div>

  <x-ui.fab :label="__('New shop')" :href="route('app.companies.create')" />
</div>
