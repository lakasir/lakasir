{{--
  Detail screens: the record's status badges, first thing under the top bar.
  <x-ui.status-row><x-ui.status-badge :status="$record->status" /></x-ui.status-row>
--}}
<div {{ $attributes->class(['flex flex-wrap items-center gap-2']) }} data-test="detail-status">{{ $slot }}</div>
