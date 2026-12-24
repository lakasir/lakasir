<div>
  <x-ui.top-bar :title="__('Report')" :back="route('app.more')" />

  <x-ui.page>
    @php($reports = $this->reports())
    @if ($reports === [])
      <x-ui.empty-state icon="heroicon-o-document-chart-bar" :title="__('No reports available')" />
    @else
      <x-ui.list inset data-test="reports-list">
        @foreach ($reports as $report)
          <x-ui.list-item wire:key="report-{{ $report['type'] }}" data-test="report-link-{{ $report['type'] }}"
            :title="$report['label']" :subtitle="$report['description']" :icon="$report['icon']" :href="$report['route']" />
        @endforeach
      </x-ui.list>
    @endif
  </x-ui.page>
</div>
