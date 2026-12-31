<div>
  @if ($locked)
    <x-filament::modal id="unlock-initial-price" width="md" :heading="__('Show initial price')"
      :description="__('Initial prices are protected. Enter the initial price password of this shop. Until the owner sets one, admins can use their login password.')">
      <x-slot name="trigger">
        <x-filament::icon-button icon="heroicon-m-lock-closed" color="gray" :label="__('Show initial price')"
          :tooltip="__('Show initial price')" data-test="unlock-initial-price" />
      </x-slot>

      <form wire:submit="unlock" class="space-y-4">
        <x-filament::input.wrapper :valid="! $errors->has('password')">
          <x-filament::input type="password" wire:model="password" autocomplete="current-password"
            :placeholder="__('Password')" :aria-label="__('Password')" required />
        </x-filament::input.wrapper>
        @error('password')
          <p class="text-sm text-danger-600 dark:text-danger-400">{{ $message }}</p>
        @enderror
        <x-filament::button type="submit">{{ __('Unlock') }}</x-filament::button>
      </form>
    </x-filament::modal>
  @endif
</div>
