<div>
  <x-ui.top-bar :title="$this->isEditing() ? __('Edit voucher') : __('New voucher')" :back="route('app.vouchers.index')" />

  <form wire:submit="save">
    <x-ui.page>
      <x-ui.input wire:model="form.name" :label="__('Name')" required />
      <x-ui.input wire:model="form.code" :label="__('Code')" required />
      <x-ui.select wire:model.live="form.type" :label="__('Type')" :options="$this->types()" :placeholder="__('Choose')" required />
      @if (($form['type'] ?? null) === 'percentage')
        <div wire:key="voucher-nominal-percent">
          <x-ui.input wire:model="form.nominal" type="number" inputmode="decimal" step="any" :label="__('Nominal')" suffix="%"
            required data-test="voucher-nominal-percent" />
        </div>
      @else
        <div wire:key="voucher-nominal-money">
          <x-ui.money-input wire:model="form.nominal" :label="__('Nominal')" required data-test="voucher-nominal-money" />
        </div>
      @endif
      <x-ui.input wire:model="form.kuota" type="number" inputmode="numeric" :label="__('Kuota')" required />
      <x-ui.date-input wire:model="form.start_date" :label="__('Start date')" required />
      <x-ui.date-input wire:model="form.expired" :label="__('Expired')" required />
      <x-ui.money-input wire:model="form.minimal_buying" :label="__('Minimal buying')" required />

      @if ($this->isEditing() && $this->allows('delete voucher'))
        <x-ui.danger-zone data-test="voucher-delete"
          wire:click="confirmDelete({{ $recordId }}, {{ \Illuminate\Support\Js::from($form['name'] ?? '') }})" />
      @endif

      <x-ui.action-bar>
        <x-ui.button type="submit" block loading="save">{{ __('Save') }}</x-ui.button>
      </x-ui.action-bar>
    </x-ui.page>
  </form>
</div>
