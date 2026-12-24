<div>
  <x-ui.top-bar :title="$this->isEditing() ? __('Edit member') : __('New member')"
    :back="$this->isEditing() ? route('app.members.show', ['record' => $recordId]) : route('app.members.index')" />

  <form wire:submit="save">
    <x-ui.page>
      <x-ui.select wire:model="form.identity_type" :label="__('Identity type')" :options="$this->identityTypes()" :placeholder="__('Choose')" />
      <x-ui.input wire:model="form.identity_number" :label="__('Identity number')" required />
      <x-ui.input wire:model="form.name" :label="__('Name')" required />
      <x-ui.input wire:model="form.code" :label="__('Code')" />
      <x-ui.input wire:model="form.address" :label="__('Address')" />
      <x-ui.input wire:model="form.email" :label="__('Contact')"
        :hint="__('Please provide a valid email address or whatsapp/phone number.')" />
      <x-ui.date-input wire:model="form.joined_date" :label="__('Joined date')" />

      <x-ui.action-bar>
        <x-ui.button type="submit" block loading="save">{{ __('Save') }}</x-ui.button>
      </x-ui.action-bar>
    </x-ui.page>
  </form>
</div>
