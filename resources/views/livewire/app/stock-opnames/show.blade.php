@php
  $stockOpname = $this->stockOpname;
  $approved = $this->isApproved();
  $types = $this->adjustmentTypes();
@endphp
<div>
  <x-ui.top-bar :title="'#' . $stockOpname->number" :back="route('app.stock-opnames.index')">
    <x-slot:actions>
      @if ($this->canUpdate())
        <x-ui.icon-button icon="heroicon-m-pencil-square" :label="__('Edit')"
          :href="route('app.stock-opnames.edit', ['record' => $recordId])" data-test="stock-opname-edit" />
      @endif
    </x-slot:actions>
  </x-ui.top-bar>

  <x-ui.page>
    <x-ui.status-row>
      @include('livewire.app.stock-opnames.partials.status-badge', ['status' => $stockOpname->status])
    </x-ui.status-row>

    <x-ui.card :padding="false">
      <dl class="divide-y divide-pos-border">
        <x-ui.detail :label="__('PIC')" :value="$stockOpname->pic ?? '—'" />
        <x-ui.detail :label="__('Date')"
          :value="$stockOpname->date ? \Illuminate\Support\Carbon::parse($stockOpname->date)->translatedFormat('d M Y') : '—'" />
      </dl>
    </x-ui.card>

    @if ($this->canUpdate())
      <x-ui.detail-actions>
        <x-ui.button icon="heroicon-m-arrow-path" wire:click="openStatusSheet" loading data-test="stock-opname-update-status">
          {{ __('Update status') }}
        </x-ui.button>
      </x-ui.detail-actions>
    @endif

    <x-ui.detail-section :title="__('Stock Opname Items')" data-test="stock-opname-items">
      @unless ($approved)
        <x-ui.scan-input wire:model="scanCode" submit="addByBarcode" continuous
          :placeholder="__('Scan or type a barcode / SKU, then Enter')" data-test="stock-opname-scan" />
        <x-ui.button variant="secondary" block icon="heroicon-m-plus" wire:click="openItemSheet" loading data-test="stock-opname-item-add">
          {{ __('Add item') }}
        </x-ui.button>
      @endunless

      @if ($this->items->isEmpty())
        <x-ui.empty-state compact icon="heroicon-o-clipboard-document-list" :title="__('No items yet')"
          :description="$approved ? null : __('Scan a product barcode to count it.')" />
      @else
        <x-ui.list inset>
          @foreach ($this->items as $item)
            <x-ui.list-item wire:key="so-item-{{ $item->id }}" :title="$item->product?->name ?? '—'"
              :subtitle="__('Current') . ' ' . (float) $item->current_stock . ' · ' . __('Actual') . ' ' . (float) $item->actual_stock . ' · ' . __('Missing') . ' ' . (float) $item->missing_stock"
              :image="$this->attachmentUrl($item->attachment)" :icon="$item->attachment ? null : 'heroicon-o-cube'"
              :wire:click="$approved ? null : 'openItemSheet(' . $item->id . ')'" data-test="so-item-{{ $item->id }}">
              <x-slot:trailing>
                <x-ui.badge>{{ $types[$item->adjustment_type] ?? $item->adjustment_type }}</x-ui.badge>
              </x-slot:trailing>
              @unless ($approved)
                <x-slot:actions>
                  <x-ui.icon-button icon="heroicon-m-trash" variant="danger" size="sm" :label="__('Delete')"
                    wire:click="confirmDeleteItem({{ $item->id }})" data-test="so-item-delete-{{ $item->id }}" />
                </x-slot:actions>
              @endunless
            </x-ui.list-item>
          @endforeach
        </x-ui.list>
      @endif
    </x-ui.detail-section>

    @if ($this->canDeleteOpname())
      <x-ui.danger-zone data-test="stock-opname-delete"
        wire:click="confirmDelete({{ $recordId }}, {{ \Illuminate\Support\Js::from('#' . $stockOpname->number) }})" />
    @endif
  </x-ui.page>

  @if ($this->canUpdate())
    <x-ui.sheet name="stock-opname-status" :title="__('Update status')">
      <form wire:submit="updateStatus" id="stock-opname-status-form">
        <x-ui.select wire:model="status" :label="__('Status')" :options="$this->statusOptions()" required />
      </form>
      <x-slot:footer>
        <x-ui.button type="submit" form="stock-opname-status-form" block loading="updateStatus">{{ __('Save') }}</x-ui.button>
      </x-slot:footer>
    </x-ui.sheet>
  @endif

  @unless ($approved)
    <x-ui.sheet name="stock-opname-item" :title="filled($itemForm['id'] ?? null) ? __('Edit item') : __('Add item')">
      <form wire:submit="saveItem" id="stock-opname-item-form" class="space-y-4">
        <x-ui.product-picker wire:model.live="itemForm.product_id" :selected-label="$itemForm['product_name'] ?? null" scan
          x-on:app-barcode-scanned.window="if (sheet === 'stock-opname-item') $wire.selectProductByCode($event.detail.code)"
          data-test="stock-opname-item-product" />
        <x-ui.select wire:model="itemForm.adjustment_type" :label="__('Adjustment type')" :options="$types" required />
        <x-ui.input wire:model.live.debounce.400ms="itemForm.actual_stock" type="number" inputmode="decimal" step="any"
          :label="__('Actual stock')" required />
        <x-ui.card :padding="false" data-test="stock-opname-item-computed">
          <dl class="divide-y divide-pos-border">
            <x-ui.detail :label="__('Current stock')" :value="is_numeric($itemForm['current_stock'] ?? null) ? (string) ((float) $itemForm['current_stock'] + 0) : '—'"
              data-test="stock-opname-item-current" />
            <x-ui.detail :label="__('Missing stock')" :value="is_numeric($itemForm['missing_stock'] ?? null) ? (string) ((float) $itemForm['missing_stock'] + 0) : '—'"
              data-test="stock-opname-item-missing" />
          </dl>
        </x-ui.card>
        <x-ui.image-picker wire:model="attachment" :label="__('Attachment')" :current="$this->attachmentUrl($itemForm['attachment'] ?? null)" />
      </form>
      <x-slot:footer>
        <x-ui.button type="submit" form="stock-opname-item-form" block loading="saveItem">{{ __('Save') }}</x-ui.button>
      </x-slot:footer>
    </x-ui.sheet>
  @endunless
</div>
