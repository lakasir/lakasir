<div>
  <x-ui.top-bar :title="__('Switch shop')" :back="route('app.more')" />

  <x-ui.page>
    @if ($this->companies->isEmpty())
      <x-ui.empty-state icon="heroicon-o-building-storefront" :title="__('No shops yet')" />
    @else
      <x-ui.list>
        @foreach ($this->companies as $company)
          <x-ui.list-item wire:key="switch-{{ $company->id }}" data-test="switch-{{ $company->id }}" :title="$company->name"
            :subtitle="$company->domain" icon="heroicon-o-building-storefront"
            wire:click="switchTo({{ $company->id }})" :disabled="! $company->enabled">
            <x-slot:trailing>
              @if ($company->id === $this->currentId())
                <x-ui.badge color="primary">{{ __('Current shop') }}</x-ui.badge>
              @elseif (! $company->enabled)
                <x-ui.badge color="gray">{{ __('Disabled') }}</x-ui.badge>
              @endif
            </x-slot:trailing>
          </x-ui.list-item>
        @endforeach
      </x-ui.list>
    @endif
  </x-ui.page>
</div>
