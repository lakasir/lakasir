{{-- Cash in / out (app.shift.movement) and this shift's movements. --}}
<div data-test="pos-cash-movement">
  <x-ui.top-bar :title="__('Cash in / out')" :back="route('app.pos')" />

  <form wire:submit="save">
    <x-ui.page>
      <x-ui.tabs variant="segmented" wire:model.live="type"
        :options="collect(\App\Enums\CashMovementType::cases())->mapWithKeys(fn ($case) => [$case->value => $case->label()])->all()" />
      <x-ui.money-input keypad wire:model="amount" :label="__('Amount')" required data-test="pos-cash-movement-amount" />
      <x-ui.input wire:model="reason" :label="__('Reason')" maxlength="255" required
        :placeholder="__('e.g. parking, drinking water')" data-test="pos-cash-movement-reason" />

      <x-ui.action-bar>
        <x-ui.button type="submit" block loading="save" data-test="pos-cash-movement-submit">{{ __('Save') }}</x-ui.button>
      </x-ui.action-bar>

      @if ($this->movements !== [])
        <x-ui.section-header :title="__('This shift')" />
        <x-ui.list inset>
          @foreach ($this->movements as $movement)
            <x-ui.list-item wire:key="pos-movement-{{ $loop->index }}" :title="$movement['reason']" :subtitle="$movement['created_at']"
              :icon="$movement['type'] === 'out' ? 'heroicon-o-arrow-up-right' : 'heroicon-o-arrow-down-left'"
              :meta="($movement['type'] === 'out' ? '-' : '+') . price_format((float) $movement['amount'])" />
          @endforeach
        </x-ui.list>
      @endif
    </x-ui.page>
  </form>
</div>
