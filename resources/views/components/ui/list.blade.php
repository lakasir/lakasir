{{--
  <x-ui.list> <x-ui.list-item .../> ... </x-ui.list>   inset: card look (side borders) inside a padded <x-ui.page>.
  grid: from 840px the rows become a 2-column (3 from 1280px) card grid. Default: on when the list belongs to a
  ListScreen and is not inset (the screen's main list); :grid="false" keeps rows.
--}}
@props(['inset' => false, 'grid' => null])
@php
  $grid = $grid ?? (!$inset && \Livewire\Livewire::current() instanceof \App\Livewire\App\ListScreen);
@endphp
<ul {{ $attributes->class([
    'divide-y divide-pos-border border-y border-pos-border bg-pos-surface',
    'border-x' => $inset,
    'app-list-grid' => $grid,
]) }}
  role="list">
  {{ $slot }}
</ul>
