<div>
  <x-ui.top-bar :title="__('General Setting')" :back="route('app.more')" />

  <x-ui.tabs wire:model.live="tab" :options="$this->tabs()" />

  <x-ui.page>
    @if ($tab === 'about')
      <form wire:submit="saveAbout" class="space-y-4" data-test="settings-about">
        <x-ui.input wire:model="about.shop_name" :label="__('Shop name')" required />
        <x-ui.select wire:model.live="about.business_type" :label="__('Business type')" :options="$this->businessTypes()" :placeholder="__('Choose')" required />
        @if (($about['business_type'] ?? null) === 'other')
          <x-ui.input wire:model="about.other_business_type" :label="__('Other')" required />
        @endif
        <x-ui.textarea wire:model="about.shop_location" :label="__('Shop location')" rows="3" required />
        <x-ui.select wire:model="about.timezone" :label="__('Timezone')" :options="$this->timezones()" :placeholder="__('Choose')"
          :hint="__('Decides the day of a sale, report and voucher for everyone in this shop.')" required />
        <x-ui.image-picker wire:model="aboutPhoto" :label="__('Photo')" :current="$this->aboutPhotoUrl()" />
        @if ($this->aboutPhotoUrl() && ! $aboutPhoto)
          <x-ui.toggle wire:model.live="removeAboutPhoto" :label="__('Remove photo')" />
        @endif
        <x-ui.action-bar>
          <x-ui.button block @click="sheet = 'confirm-about'">{{ __('Save') }}</x-ui.button>
        </x-ui.action-bar>
      </form>
      <x-ui.confirm-sheet name="confirm-about" :title="__('Save changes?')" action="saveAbout" :confirm-label="__('Save')" />
    @elseif ($tab === 'app')
      <div class="space-y-4" data-test="settings-app">
        <x-ui.select wire:model="setting.currency" :label="__('Currency')" :options="[
            'IDR' => 'IDR',
            'MXN' => 'MXN',
            'USD' => 'USD',
        ]" :placeholder="__('Choose')" />
        <x-ui.select wire:model="setting.minimum_stock_nofication" :label="__('Minimum stock nofication')"
          :options="[
              0 => 0,
              5 => 5,
              10 => 10,
              20 => 20,
              50 => 50,
          ]" :placeholder="__('Choose')" />
        <x-ui.input wire:model="setting.default_tax" type="number" inputmode="decimal" step="any" suffix="%" :label="__('Default tax')" />
        @if ($this->canManageCashDrawer())
          <x-ui.select wire:model="setting.cash_drawer_enabled" :label="__('Cash drawer')" :options="['0' => __('Inactive'), '1' => __('Active')]" />
          <x-ui.input wire:model="setting.shift_reminder_hours" type="number" inputmode="numeric" placeholder="8" :suffix="__('hours')"
            :label="__('Shift reminder')" :hint="__('Remind the cashier to close a shift open this long. 0 turns it off.')" />
        @endif
        @if ($this->canSecureInitialPrice())
          <x-ui.toggle wire:model.live="setting.secure_initial_price_enabled" :label="__('Hide initial price')"
            :description="__('Initial prices and profit stay hidden until the user enters their password.')" data-test="setting-secure-initial-price" />
          @if ($setting['secure_initial_price_enabled'] && $this->canSetPricePassword())
            <x-ui.card :title="__('Initial price password')" data-test="setting-price-password">
              <div class="space-y-4">
                <x-ui.input wire:model="pricePassword.password" type="password" autocomplete="new-password" :label="__('New password')"
                  :hint="__('One password for this shop: anyone who knows it can see initial prices. Leave empty to keep the current one.')" />
                <x-ui.input wire:model="pricePassword.password_confirmation" type="password" autocomplete="new-password"
                  :label="__('Confirm New Password')" />
                <x-ui.input wire:model="pricePassword.current" type="password" autocomplete="current-password"
                  :label="__('Login password')" :hint="__('Needed to set a new password.')" />
              </div>
            </x-ui.card>
          @endif
        @endif
        <x-ui.action-bar>
          <x-ui.button block @click="sheet = 'confirm-app'">{{ __('Save') }}</x-ui.button>
        </x-ui.action-bar>
      </div>
      <x-ui.confirm-sheet name="confirm-app" :title="__('Save changes?')" action="saveApp" :confirm-label="__('Save')" />
    @elseif ($tab === 'feature' && $this->allows('access feature flag'))
      <div class="space-y-4" data-test="settings-feature">
        <x-ui.card>
          @foreach ($this->featureLabels() as $name => $label)
            <x-ui.toggle wire:key="feature-{{ $name }}" wire:model="flags.{{ $name }}" :label="$label" />
          @endforeach
        </x-ui.card>
        <x-ui.action-bar>
          <x-ui.button block @click="sheet = 'confirm-feature'">{{ __('Save') }}</x-ui.button>
        </x-ui.action-bar>
      </div>
      <x-ui.confirm-sheet name="confirm-feature" :title="__('Save changes?')" action="saveFeature" :confirm-label="__('Save')" />
    @elseif ($tab === 'license')
      <div class="space-y-4" data-test="settings-license">
        <x-ui.textarea wire:model="licenseToken" :label="__('License key')" rows="4" :hint="__('Plan') . ': ' . $this->plan()" />
        <x-ui.action-bar>
          <x-ui.button block @click="sheet = 'confirm-license'">{{ __('Save') }}</x-ui.button>
        </x-ui.action-bar>
      </div>
      <x-ui.confirm-sheet name="confirm-license" :title="__('Save changes?')" action="saveLicense" :confirm-label="__('Save')" />
    @endif

    <x-ui.list>
      <x-ui.list-item :title="__('Profile')" icon="heroicon-o-user-circle" :href="route('app.profile')" />
    </x-ui.list>
  </x-ui.page>
</div>
