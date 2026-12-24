<div>
  <x-ui.top-bar :title="$this->voucher->name" :back="route('app.vouchers.index')">
    <x-slot:actions>
      @if ($this->allows('update voucher'))
        <x-ui.icon-button icon="heroicon-m-pencil-square" :label="__('Edit')"
          :href="route('app.vouchers.edit', ['record' => $recordId])" data-test="voucher-edit" />
      @endif
    </x-slot:actions>
  </x-ui.top-bar>

  <x-ui.page>
    <x-ui.status-row>
      <x-ui.status-badge :status="$this->isExpired() ? 'expired' : 'active'" data-test="voucher-status" />
    </x-ui.status-row>

    <x-ui.card :padding="false">
      <dl class="divide-y divide-pos-border">
        <x-ui.detail :label="__('Name')" :value="$this->voucher->name" />
        <x-ui.detail :label="__('Code')" :value="$this->voucher->code" />
        <x-ui.detail :label="__('Type')" :value="$this->typeLabel()" />
        <x-ui.detail :label="__('Nominal')" :value="$this->nominal()" />
        <x-ui.detail :label="__('Kuota')" :value="number_format((int) $this->voucher->kuota)" />
        <x-ui.detail :label="__('Minimal buying')" :value="price_format((float) $this->voucher->minimal_buying)" />
        <x-ui.detail :label="__('Start date')" :value="$this->date($this->voucher->start_date)" />
        <x-ui.detail :label="__('Expired')" :value="$this->date($this->voucher->expired)" />
      </dl>
    </x-ui.card>

    @if ($this->canSeeSellings())
      @include('livewire.app.partials.related-sellings', ['title' => __('Sales using this voucher'), 'test' => 'voucher-sellings', 'withDiscount' => true])
    @endif

    @if ($this->allows('delete voucher'))
      <x-ui.danger-zone data-test="voucher-delete"
        wire:click="confirmDelete({{ $recordId }}, {{ \Illuminate\Support\Js::from($this->voucher->name) }})" />
    @endif
  </x-ui.page>
</div>
