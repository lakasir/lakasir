{{--
  Active filters under the search bar: one removable chip per filter and a Reset chip. Renders nothing when empty.
  <x-ui.filter-chips :chips="$this->filterChips()" />
  chips: [key => label] (ListScreen::filterChips(); a key may join several filter keys with "|", e.g. a date range).
  A chip calls clearFilter(key), Reset calls resetFilters().
--}}
@props(['chips' => []])
@if ($chips !== [])
  <x-ui.chip-group {{ $attributes->merge(['data-test' => 'filter-chips']) }}>
    @foreach ($chips as $key => $label)
      <x-ui.chip wire:key="filter-chip-{{ str_replace('|', '-', $key) }}" active removable
        wire:click="clearFilter({{ \Illuminate\Support\Js::from((string) $key) }})"
        data-test="filter-chip-{{ str_replace('|', '-', $key) }}">{{ $label }}</x-ui.chip>
    @endforeach
    <x-ui.chip wire:click="resetFilters" icon="heroicon-m-arrow-path" data-test="filter-chips-reset">{{ __('Reset') }}</x-ui.chip>
  </x-ui.chip-group>
@endif
