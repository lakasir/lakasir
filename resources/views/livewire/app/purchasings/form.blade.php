<div>
  <x-ui.top-bar :title="$this->title()"
    :back="$this->isEditing() ? route('app.purchasings.show', ['record' => $recordId]) : route('app.purchasings.index')" />

  <form wire:submit="save">
    <x-ui.page>
      <div class="space-y-1">
        <x-ui.select wire:model.live="form.supplier_id" :label="__('Supplier')" :options="$this->suppliers"
          :placeholder="__('Choose')" required />
        @if ($this->canCreateSupplier())
          <button type="button" class="text-sm font-semibold text-pos-primary" wire:click="openSupplierSheet"
            data-test="purchasing-new-supplier">+ {{ __('New supplier') }}</button>
        @endif
      </div>
      <x-ui.input :value="$this->supplierPhone ?? ''" :label="__('Supplier phone number')" readonly />
      <x-ui.select wire:model="form.payment_method_id" :label="__('Payment method')" :options="$this->paymentMethods"
        :placeholder="__('Choose')" required />
      <x-ui.date-input wire:model="form.date" :label="__('Date')" required />
      <x-ui.date-input wire:model="form.due_date" :label="__('Due date')" required />
      <x-ui.image-picker wire:model="image" :label="__('Image')" :current="$this->imageUrl()" />

      <x-ui.action-bar>
        <x-ui.button type="submit" block loading="save">{{ __('Save') }}</x-ui.button>
      </x-ui.action-bar>
    </x-ui.page>
  </form>

  @if ($this->canCreateSupplier())
    <x-ui.sheet name="new-supplier" :title="__('New supplier')">
      <form wire:submit="createSupplier" id="new-supplier-form" class="space-y-4">
        <x-ui.input wire:model="newSupplier.name" :label="__('Name')" required />
        <x-ui.input wire:model="newSupplier.phone_number" type="tel" inputmode="tel" :label="__('Phone number')" required />
        <x-ui.input wire:model="newSupplier.contact_name" :label="__('Contact name')" />
        <x-ui.input wire:model="newSupplier.email" type="email" inputmode="email" :label="__('Email')" />
        <x-ui.textarea wire:model="newSupplier.address" :label="__('Address')" rows="2" />
        <x-ui.input wire:model="newSupplier.city" :label="__('City')" />
        <x-ui.input wire:model="newSupplier.country" :label="__('Country')" />
        <x-ui.input wire:model="newSupplier.postal_code" inputmode="numeric" :label="__('Postal code')" />
      </form>
      <x-slot:footer>
        <x-ui.button type="submit" form="new-supplier-form" block loading="createSupplier">{{ __('Save') }}</x-ui.button>
      </x-slot:footer>
    </x-ui.sheet>
  @endif
</div>
