@if ($total > $limit)
  <x-ui.button variant="ghost" block wire:click="showMore" loading data-test="report-show-more">
    {{ __('Show more') }} ({{ $total - $limit }})
  </x-ui.button>
@endif
