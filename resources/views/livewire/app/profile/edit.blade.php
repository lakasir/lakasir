<div>
  <x-ui.top-bar :title="__('Profile')" :back="route('app.more')" />

  <form wire:submit="save">
    <x-ui.page>
      @if ($this->photoEnabled())
        <x-ui.image-picker wire:model="photo" :label="__('Photo')" :current="$this->photoUrl()" />
        @if ($this->photoUrl() && ! $photo)
          <x-ui.toggle wire:model.live="removePhoto" :label="__('Remove photo')" />
        @endif
      @endif

      <x-ui.input wire:model="form.name" :label="__('Name')" autocomplete="name" />
      <x-ui.input wire:model="form.email" type="email" inputmode="email" autocomplete="email" :label="__('Email')" required />
      <x-ui.input wire:model="form.phone" type="tel" inputmode="tel" :label="__('Phone')" />
      <x-ui.input wire:model="form.address" :label="__('Address')" />
      <x-ui.select wire:model="form.default_company_id" :label="__('Default shop')" :options="$this->companies()"
        :placeholder="__('First shop')" :hint="__('The shop entered after signing in.')" />
      <x-ui.select wire:model="form.timezone" :label="__('Timezone')" :options="$this->timezones()" :placeholder="__('Choose')" required />
      <x-ui.select wire:model="form.locale" :label="__('Language')" :options="$this->locales()" :placeholder="__('Choose')" required />

      <x-ui.section-header :title="__('Change password')" />
      <x-ui.input wire:model="form.password" type="password" autocomplete="new-password" :label="__('New password')"
        :hint="__('Leave empty to keep the current password.')" />
      <x-ui.input wire:model="form.password_confirmation" type="password" autocomplete="new-password" :label="__('Confirm New Password')" />

      <x-ui.list>
        <x-ui.list-item :title="__('Switch shop')" icon="heroicon-o-arrows-right-left" :href="route('app.shops.switch')" />
      </x-ui.list>

      <x-ui.action-bar>
        <x-ui.button type="submit" block loading="save">{{ __('Save') }}</x-ui.button>
      </x-ui.action-bar>
    </x-ui.page>
  </form>
</div>
