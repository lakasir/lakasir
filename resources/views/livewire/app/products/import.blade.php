<div>
  <x-ui.top-bar :title="__('Import product')" :back="route('app.products.index')" />

  <form wire:submit="import">
    <x-ui.page>
      <x-ui.card>
        <div class="space-y-3">
          <x-ui.file-input wire:model="file" id="import-file" :label="__('CSV file')" accept=".csv,text/csv" required
            :placeholder="__('Choose a CSV file')" :hint="__('The first row must hold the column names.')"
            data-test="import-file" />
          <x-ui.button variant="ghost" size="sm" icon="heroicon-m-arrow-down-tray" wire:click="downloadExample">
            {{ __('Download example CSV') }}
          </x-ui.button>
        </div>
      </x-ui.card>

      @if ($csvColumns !== [])
        <x-ui.card :title="__('Columns')">
          <div class="space-y-4">
            @foreach ($this->columns() as $column)
              <x-ui.select wire:key="map-{{ $column->getName() }}" wire:model="columnMap.{{ $column->getName() }}"
                :label="$column->getLabel()" :required="$column->isMappingRequired()" :placeholder="__('Skip')"
                :options="array_combine($csvColumns, $csvColumns)" />
            @endforeach
          </div>
        </x-ui.card>

        <x-ui.action-bar>
          <x-ui.button type="submit" block loading="import" icon="heroicon-m-arrow-up-tray" data-test="import-start">
            {{ __('Import') }}
          </x-ui.button>
        </x-ui.action-bar>
      @endif
    </x-ui.page>
  </form>
</div>
