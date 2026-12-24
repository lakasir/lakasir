<div>
  <x-ui.top-bar :title="$this->isEditing() ? __('Edit user') : __('New user')" :back="route('app.users.index')" />

  <form wire:submit="save">
    <x-ui.page>
      <x-ui.input wire:model="form.name" :label="__('Name')" required />
      <x-ui.input wire:model="form.email" type="email" inputmode="email" autocomplete="off" :label="__('Email')" required />
      <x-ui.input wire:model="form.phone" type="tel" inputmode="tel" :label="__('Phone')" />
      <x-ui.input wire:model="form.address" :label="__('Address')" />
      <x-ui.input wire:model="form.password" type="password" autocomplete="new-password" :label="__('Password')"
        :hint="$this->isEditing() ? __('Leave empty to keep the current password.') : null" :required="! $this->isEditing()" />
      <x-ui.input wire:model="form.password_confirmation" type="password" autocomplete="new-password" :label="__('Confirm New Password')" />

      @if ($this->showsRoles())
        <x-ui.select wire:model="form.role" :label="__('Role')" :options="$this->roles()" :placeholder="__('Choose')" />
      @endif

      @if ($this->isEditing() && $this->allows('delete user'))
        <x-ui.danger-zone data-test="user-delete"
          wire:click="confirmDelete({{ $recordId }}, {{ \Illuminate\Support\Js::from($form['name'] ?? '') }})" />
      @endif

      <x-ui.action-bar>
        <x-ui.button type="submit" block loading="save">{{ __('Save') }}</x-ui.button>
      </x-ui.action-bar>
    </x-ui.page>
  </form>
</div>
