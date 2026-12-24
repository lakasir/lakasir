<div>
  <x-ui.top-bar :title="$this->isEditing() ? __('Edit table') : __('New table')" :back="route('app.tables.index')" />

  <form wire:submit="save">
    <x-ui.page>
      <x-ui.input wire:model="form.number" :label="__('Number')" required />

      <x-ui.action-bar>
        <x-ui.button type="submit" block loading="save">{{ __('Save') }}</x-ui.button>
      </x-ui.action-bar>
    </x-ui.page>
  </form>
</div>
