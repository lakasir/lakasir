<div>
  <x-ui.top-bar :title="$this->title()"
    :back="$this->isEditing() ? route('app.stock-opnames.show', ['record' => $recordId]) : route('app.stock-opnames.index')" />

  <form wire:submit="save">
    <x-ui.page>
      <x-ui.input :value="$this->pic()" :label="__('PIC')" readonly />
      <x-ui.date-input wire:model="form.date" :label="__('Date')" required data-test="stock-opname-date" />

      <x-ui.action-bar>
        <x-ui.button type="submit" block loading="save" data-test="stock-opname-save">{{ __('Save') }}</x-ui.button>
      </x-ui.action-bar>
    </x-ui.page>
  </form>
</div>
