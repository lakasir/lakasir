{{-- Shift report (app.shift.report): a drawer's summary with print. --}}
@php
  $report = $this->report;
@endphp
<div data-test="pos-shift-report-screen">
  <x-ui.top-bar :title="__('Shift report')" :back="route('app.pos')">
    @if ($report)
      <x-slot:actions>
        <x-ui.icon-button icon="heroicon-m-printer" :label="__('Print shift report')"
          @click="appPosPrint('shift', {{ (int) $report['id'] }})" />
      </x-slot:actions>
    @endif
  </x-ui.top-bar>

  <x-ui.page>
    @if ($report)
      @include('livewire.app.shift.partials.summary', ['summary' => $report])
      @if (count($report['movements']))
        <x-ui.section-header :title="__('Cash in / out')" />
        <x-ui.list inset>
          @foreach ($report['movements'] as $movement)
            <x-ui.list-item wire:key="report-movement-{{ $loop->index }}" :title="$movement['reason']" :subtitle="$movement['created_at']"
              :meta="($movement['type'] === 'out' ? '-' : '+') . price_format((float) $movement['amount'])" />
          @endforeach
        </x-ui.list>
      @endif
      <x-ui.action-bar>
        <x-ui.button block icon="heroicon-m-printer" @click="appPosPrint('shift', {{ (int) $report['id'] }})"
          data-test="pos-print-shift-report">{{ __('Print shift report') }}</x-ui.button>
      </x-ui.action-bar>
    @else
      <x-ui.empty-state icon="heroicon-o-document-chart-bar" :title="__('No shift yet')" />
    @endif
  </x-ui.page>

  @include('livewire.app.pos.partials.print')
</div>
