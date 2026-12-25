{{--
  The filter sheet of a ListScreen, with Reset and Apply in the footer.
  Controls bind the draft, not live: `wire:model="filterDraft.<key>"`. Nothing is queried until Apply
  (ListScreen::applyFilterDraft()) copies the draft into `$filters` (URL `?f[]`, list reload). Opening the
  sheet starts the draft from the active filters, so closing it without Apply discards the changes.

  <x-ui.filter-sheet name="supplier-filters">
    <x-ui.select wire:model="filterDraft.is_cash" :label="__('Cash')" :options="$this->yesNoOptions()" :placeholder="__('All')" />
  </x-ui.filter-sheet>

  Props: name, reset (Livewire method, default resetFilters).
--}}
@props([
    'name',
    'reset' => 'resetFilters',
])
<x-ui.sheet :name="$name" :title="__('Filter')" {{ $attributes }}
  x-init="$watch('sheet', value => { if (value === '{{ $name }}') $wire.filterDraft = { ...JSON.parse(JSON.stringify($wire.filters ?? {})) } })">
  <div class="space-y-4" data-test="filter-sheet-{{ $name }}">
    {{ $slot }}
  </div>
  <x-slot:footer>
    <div class="flex gap-2">
      <x-ui.button variant="secondary" class="flex-1" wire:click="{{ $reset }}" @click="sheet = null" data-test="filter-sheet-reset">
        {{ __('Reset') }}
      </x-ui.button>
      <x-ui.button class="flex-1" wire:click="applyFilterDraft" @click="sheet = null" data-test="filter-sheet-apply">
        {{ __('Apply') }}
      </x-ui.button>
    </div>
  </x-slot:footer>
</x-ui.sheet>
