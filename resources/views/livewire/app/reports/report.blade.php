@php
  $report = $this->report;
  $locked = $this->initialPriceLocked();
  $links = collect(\App\Livewire\App\Reports\ReportScreen::types())
      ->filter(fn ($item) => $this->allows($item['permission']))
      ->mapWithKeys(fn ($item, $type) => [route('app.reports.' . $type) => __($item['label'])])
      ->all();
@endphp
<div>
  <x-ui.top-bar :title="$this->label()" :back="route('app.reports.index')" />

  @if (count($links) > 1)
    <x-ui.tabs :links="$links" data-test="report-tabs" />
  @endif

  <x-ui.page>
    <form wire:submit="generate" class="space-y-4" data-test="report-form">
      <div class="grid grid-cols-2 gap-3">
        <x-ui.date-input wire:model="startDate" :label="__('Start date')" required />
        <x-ui.date-input wire:model="endDate" :label="__('End date')" required />
      </div>
      <div class="flex gap-2">
        <x-ui.button type="submit" class="flex-1" loading="generate" icon="heroicon-m-arrow-path" data-test="report-generate">{{ __('Generate') }}</x-ui.button>
        <x-ui.button variant="secondary" class="flex-1" wire:click="downloadPdf" loading icon="heroicon-m-arrow-down-on-square"
          data-test="report-pdf">{{ __('Download as PDF') }}</x-ui.button>
      </div>
    </form>

    @if ($locked)
      <div class="flex items-center justify-between gap-3 border border-pos-border bg-pos-surface px-4 py-3 text-sm" data-test="report-initial-price-locked">
        <span class="text-pos-muted">{{ __('Initial prices and profit are hidden.') }}</span>
        <x-ui.initial-price :locked="true" unlock />
      </div>
    @endif

    <div wire:loading.delay wire:target="generate"><x-ui.skeleton variant="card" :count="2" /></div>

    <div wire:loading.remove wire:target="generate" class="space-y-4" data-test="report-summary">
      @if ($report)
        <p class="text-sm text-pos-muted">{{ __('Period') }}: <span class="font-semibold text-pos-text">{{ $report['header']['start_date'] }} - {{ $report['header']['end_date'] }}</span></p>
        @include('livewire.app.reports.partials.' . $this->type(), ['report' => $report, 'limit' => $limit])
      @endif
    </div>
  </x-ui.page>

  @if ($locked)
    @include('livewire.app.partials.unlock-initial-price')
  @endif
</div>
