{{-- Open-shift gate (app.shift.open). --}}
<div data-test="pos-shift-gate">
  <x-ui.top-bar :title="__('Start a shift')" />

  <x-ui.page>
    @if ($this->allows('open cash drawer'))
      <div x-data="{ cash: '' }" class="mx-auto max-w-md space-y-4" data-test="pos-open-shift">
        <div class="text-center">
          <div class="mx-auto mb-3 flex h-14 w-14 items-center justify-center rounded-full bg-pos-primary-soft text-pos-primary">
            <x-ui.icon name="heroicon-o-banknotes" class="h-7 w-7" />
          </div>
          <h2 class="text-lg font-semibold">{{ __('Start a shift') }}</h2>
          <p class="mt-1 text-sm text-pos-muted">{{ __('Count the cash in the drawer and enter it to start selling.') }}</p>
        </div>
        <x-ui.field :label="__('Starting cash')">
          <div class="border border-pos-input-border bg-pos-fill px-4 py-3 text-right text-2xl font-semibold pos-num"
            :class="cash === '' && 'text-pos-muted'" x-text="appMoney(cash || 0)" data-test="pos-opening-cash"></div>
        </x-ui.field>
        <x-ui.keypad model="cash" x-on:app-keypad-enter="$wire.openShift(cash || '0')" />
        <x-ui.button block size="lg" @click="$wire.openShift(cash || '0')" loading="openShift" data-test="pos-open-shift-submit">
          {{ __('Open shift') }}
        </x-ui.button>
      </div>
    @else
      <x-ui.empty-state icon="heroicon-o-lock-closed" :title="__('Start a shift')"
        :description="__('The shift is closed. Ask a supervisor to open it, then refresh.')" data-test="pos-shift-ask-supervisor">
        <x-ui.button variant="secondary" icon="heroicon-m-arrow-path" wire:click="refreshShift" loading
          data-test="pos-shift-refresh">{{ __('Refresh') }}</x-ui.button>
      </x-ui.empty-state>
    @endif
  </x-ui.page>
</div>
