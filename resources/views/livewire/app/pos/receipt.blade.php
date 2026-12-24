{{-- A sale's receipt (app.pos.history.show) with reprint. --}}
<div data-test="pos-receipt-screen">
  <x-ui.top-bar :title="$this->selling->code" :back="route('app.pos.history')">
    <x-slot:actions>
      <x-ui.icon-button icon="heroicon-m-printer" :label="__('Print')" @click="appPosPrint('receipt', {{ $recordId }})"
        data-test="pos-receipt-print" />
    </x-slot:actions>
  </x-ui.top-bar>

  <x-ui.page>
    <x-ui.card>
      @include('livewire.app.pos.partials.receipt', ['selling' => $this->selling])
    </x-ui.card>
    <x-ui.action-bar>
      <x-ui.button block icon="heroicon-m-printer" @click="appPosPrint('receipt', {{ $recordId }})">{{ __('Print') }}</x-ui.button>
    </x-ui.action-bar>
  </x-ui.page>

  @include('livewire.app.pos.partials.print')
</div>
