<div>
  <x-ui.top-bar :title="$this->isEditing() ? __('Edit category') : __('New category')" :back="route('app.categories.index')" />

  <form wire:submit="save">
    <x-ui.page>
      <x-ui.input wire:model="form.name" :label="__('Name')" required data-test="category-name" />

      @if ($this->isEditing() && $this->allows('delete category'))
        <x-ui.danger-zone data-test="category-delete"
          wire:click="confirmDelete({{ $recordId }}, {{ \Illuminate\Support\Js::from($this->record->name) }})" />
      @endif

      <x-ui.action-bar>
        <x-ui.button type="submit" block loading="save" data-test="category-save">{{ __('Save') }}</x-ui.button>
      </x-ui.action-bar>
    </x-ui.page>
  </form>
</div>
