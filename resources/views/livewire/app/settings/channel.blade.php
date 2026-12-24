<div>
  <x-ui.top-bar :title="__('Channel Setting')" :back="route('app.more')" />

  <form wire:submit="save">
    <x-ui.page>
      <x-ui.input wire:model="ppn" type="number" inputmode="decimal" step="any" suffix="%" :label="__('VAT on platform commission (%)')"
        :hint="__('VAT on the platform commission, not the sales tax charged to the customer.')" />

      <x-ui.section-header :title="__('Delivery channels')" />
      @foreach ($this->deliveryChannels() as $case)
        <x-ui.card :title="$case->label()" wire:key="channel-{{ $case->value }}" data-test="channel-{{ $case->value }}">
          <div class="grid grid-cols-2 gap-3">
            <x-ui.input wire:model="channels.{{ $case->value }}.percent" type="number" inputmode="decimal" step="any" suffix="%" :label="__('Commission (%)')" />
            <x-ui.money-input wire:model="channels.{{ $case->value }}.fixed" :label="__('Fixed fee per order')" />
          </div>
        </x-ui.card>
      @endforeach

      <x-ui.action-bar>
        <x-ui.button type="submit" block loading="save">{{ __('Save') }}</x-ui.button>
      </x-ui.action-bar>
    </x-ui.page>
  </form>
</div>
