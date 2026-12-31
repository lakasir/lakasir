<x-ui.sheet name="unlock-initial-price" :title="__('Show initial price')">
  <form wire:submit="unlockInitialPrice" class="space-y-4" id="unlock-initial-price-form">
    <p class="text-sm text-pos-muted">{{ __('Initial prices are protected. Enter the initial price password of this shop. Until the owner sets one, admins can use their login password.') }}</p>
    <x-ui.input wire:model="initialPricePassword" type="password" autocomplete="current-password" :label="__('Password')"
      required />
  </form>
  <x-slot:footer>
    <x-ui.button type="submit" form="unlock-initial-price-form" block loading="unlockInitialPrice">{{ __('Unlock') }}</x-ui.button>
  </x-slot:footer>
</x-ui.sheet>
