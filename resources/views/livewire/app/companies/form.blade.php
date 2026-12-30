<div>
  <x-ui.top-bar :title="$this->isEditing() ? __('Edit shop') : __('New shop')" :back="route('app.companies.index')" />

  <form wire:submit="save">
    <x-ui.page>
      <x-ui.input wire:model="form.name" :label="__('Name')" required />
      <x-ui.input wire:model="form.domain" :label="__('Domain')" :hint="__('Optional. The POS app signs in by domain.')" />
      @if ($this->isEditing())
        <x-ui.toggle wire:model="form.enabled" :label="__('Enabled')" />
        @error('form.enabled')
          <p class="text-xs text-pos-danger" role="alert">{{ $message }}</p>
        @enderror
      @endif

      @if ($this->mayAssignUsers())
        <x-ui.card :title="__('Users')" data-test="company-users">
          <x-ui.search-bar wire:model.live.debounce.300ms="userSearch" :placeholder="__('Search users')" />
          <div class="mt-2">
            @forelse ($this->userOptions as $user)
              <x-ui.checkbox wire:key="company-user-{{ $user->id }}" wire:model="form.users" value="{{ $user->id }}"
                :label="$user->name ?: $user->email" :description="$user->email" />
            @empty
              <p class="text-sm text-pos-muted">{{ __('Nothing matches your search') }}</p>
            @endforelse
          </div>
        </x-ui.card>
      @endif

      <x-ui.action-bar>
        <x-ui.button type="submit" block loading="save">{{ __('Save') }}</x-ui.button>
      </x-ui.action-bar>
    </x-ui.page>
  </form>
</div>
