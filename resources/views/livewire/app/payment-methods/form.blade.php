<div>
  <x-ui.top-bar :title="$this->isEditing() ? __('Edit payment method') : __('New payment method')" :back="route('app.payment-methods.index')" />

  <form wire:submit="save">
    <x-ui.page>
      <x-ui.input wire:model="form.name" :label="__('Name')" required />
      <x-ui.select wire:model="form.channel" :label="__('Sales channel')" :options="$this->channels()" :placeholder="__('Every sale')"
        :hint="__('A method with a channel is only offered on sales from that channel.')" />

      <x-ui.card>
        <x-ui.toggle wire:model.live="form.is_cash" :label="__('Cash')" />
        <x-ui.toggle wire:model="form.is_debit" :label="__('Debit')" />
        <x-ui.toggle wire:model="form.is_credit" :label="__('Credit')" />
        <x-ui.toggle wire:model="form.is_wallet" :label="__('Wallet')" />
        <x-ui.toggle wire:model.live="form.is_qris" label="QRIS" />
      </x-ui.card>

      @if (! empty($form['is_qris']))
        <x-ui.image-picker wire:model="qrisImage" :label="__('QRIS image')" :current="$this->record?->qris_image_url"
          :hint="__('The static merchant QRIS code shown to the customer in the POS app.')" />
      @endif

      @if ($this->isEditing() && $this->canDeleteRecord())
        <x-ui.danger-zone data-test="payment-method-delete"
          wire:click="confirmDelete({{ $recordId }}, {{ \Illuminate\Support\Js::from($form['name'] ?? '') }})" />
      @endif

      <x-ui.action-bar>
        <x-ui.button type="submit" block loading="save">{{ __('Save') }}</x-ui.button>
      </x-ui.action-bar>
    </x-ui.page>
  </form>
</div>
