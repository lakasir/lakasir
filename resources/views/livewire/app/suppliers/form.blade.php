<div>
  <x-ui.top-bar :title="$this->isEditing() ? __('Edit supplier') : __('New supplier')"
    :back="$this->isEditing() ? route('app.suppliers.show', ['record' => $recordId]) : route('app.suppliers.index')" />

  <form wire:submit="save">
    <x-ui.page>
      <x-ui.input wire:model="form.name" :label="__('Name')" required />
      <x-ui.input wire:model="form.phone_number" type="tel" inputmode="tel" :label="__('Phone number')" required />
      <x-ui.input wire:model="form.contact_name" :label="__('Contact name')" />
      <x-ui.input wire:model="form.email" type="email" inputmode="email" :label="__('Email')" />
      <x-ui.textarea wire:model="form.address" :label="__('Address')" rows="3" />
      <x-ui.input wire:model="form.city" :label="__('City')" />
      <x-ui.input wire:model="form.country" :label="__('Country')" />
      <x-ui.input wire:model="form.postal_code" inputmode="numeric" :label="__('Postal code')" />

      <x-ui.action-bar>
        <x-ui.button type="submit" block loading="save">{{ __('Save') }}</x-ui.button>
      </x-ui.action-bar>
    </x-ui.page>
  </form>
</div>
