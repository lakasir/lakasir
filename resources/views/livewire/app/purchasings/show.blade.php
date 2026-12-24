@php
  $purchasing = $this->purchasing;
  $presenter = \App\Livewire\App\Purchasings\PurchasingPresenter::class;
  $approved = $this->isApproved();
  $canChangeItems = $this->canChangeItems();
  $imageUrl = $this->imageUrl();
  $locked = $this->initialPriceLocked();
@endphp
<div>
  <x-ui.top-bar :title="'#' . $purchasing->number" :back="route('app.purchasings.index')">
    <x-slot:actions>
      @if ($this->canUpdate())
        <x-ui.icon-button icon="heroicon-m-pencil-square" :label="__('Edit')"
          :href="route('app.purchasings.edit', ['record' => $recordId])" data-test="purchasing-edit" />
      @endif
    </x-slot:actions>
  </x-ui.top-bar>

  <x-ui.page>
    <x-ui.status-row data-test="purchasing-badges">
      <x-ui.status-badge :status="$purchasing->status" />
      <x-ui.status-badge :status="\App\Livewire\App\Support\StatusBadge::paid((bool) $purchasing->payment_status)" />
    </x-ui.status-row>

    <x-ui.card :padding="false">
      <dl class="divide-y divide-pos-border">
        <x-ui.detail :label="__('Supplier')" :value="$purchasing->supplier?->name ?? '—'" />
        <x-ui.detail :label="__('Supplier phone number')" :value="$purchasing->supplier?->phone_number ?: '—'" />
        <x-ui.detail :label="__('Payment method')" :value="$purchasing->paymentMethod?->name ?? '—'" />
        <x-ui.detail :label="__('Date')" :value="$presenter::date($purchasing->date)" />
        <x-ui.detail :label="__('Due date')" :value="$presenter::date($purchasing->due_date)" />
        <x-ui.detail :label="__('Approved at')" :value="$presenter::dateTime($purchasing->approved_at)" />
      </dl>
    </x-ui.card>

    <x-ui.detail-actions>
      @if (! $approved)
        <x-ui.button icon="heroicon-m-arrow-path" wire:click="openStatusSheet" loading
          data-test="purchasing-update-status">{{ __('Update status') }}</x-ui.button>
      @endif
      <x-ui.button :variant="$purchasing->payment_status || ! $approved ? 'secondary' : 'primary'"
        :icon="$purchasing->payment_status ? 'heroicon-m-clock' : 'heroicon-m-check-circle'"
        wire:click="togglePaid" loading data-test="purchasing-toggle-paid">
        {{ $purchasing->payment_status ? __('Set unpaid') : __('Set paid') }}
      </x-ui.button>
    </x-ui.detail-actions>

    @if ($imageUrl)
      <x-ui.card :title="__('Image')">
        <a href="{{ $imageUrl }}" target="_blank" rel="noopener">
          <img src="{{ $imageUrl }}" alt="" class="max-h-64 w-full object-contain">
        </a>
      </x-ui.card>
    @endif

    <x-ui.detail-section :title="__('Items')" data-test="purchasing-stocks">
      @if ($canChangeItems)
        <x-ui.scan-input wire:model="barcode" submit="addByBarcode" continuous
          :placeholder="__('Scan or type a barcode / SKU, then Enter')" data-test="purchasing-barcode" />
        <x-ui.button variant="secondary" block icon="heroicon-m-plus" wire:click="openAddItem" loading
          data-test="purchasing-add-item">{{ __('Add item') }}</x-ui.button>
      @endif

      @if ($purchasing->stocks->isEmpty())
        <x-ui.empty-state compact icon="heroicon-o-archive-box" :title="__('No items yet')"
          :description="$canChangeItems ? __('Scan a product barcode or add an item.') : null" />
      @else
        <x-ui.list inset>
          @foreach ($purchasing->stocks as $stock)
            <x-ui.list-item wire:key="stock-{{ $stock->id }}" data-test="stock-{{ $stock->id }}"
              :title="$stock->product?->name ?? __('Deleted product')" :image="$stock->product?->hero_image"
              :meta="$this->initialPriceText($stock->total_initial_price)"
              :subtitle="((float) $stock->init_stock + 0) . ' × ' . $this->initialPriceText($stock->initial_price) . ' · ' . __('Sell') . ' ' . price_format((float) $stock->selling_price)">
              @if ($stock->expired)
                <span class="mt-0.5 block text-xs text-pos-muted">{{ __('Expired') }}: {{ $presenter::date($stock->expired) }}</span>
              @endif
              @if ($canChangeItems)
                <span class="mt-2 flex justify-end gap-1">
                  <x-ui.button size="sm" variant="secondary" icon="heroicon-m-pencil-square"
                    wire:click="openEditItem({{ $stock->id }})" data-test="stock-edit-{{ $stock->id }}">{{ __('Edit') }}</x-ui.button>
                  <x-ui.icon-button icon="heroicon-m-x-mark" variant="danger" size="sm" :label="__('Delete')"
                    wire:click="confirmDeleteItem({{ $stock->id }})" data-test="stock-delete-{{ $stock->id }}" />
                </span>
              @endif
            </x-ui.list-item>
          @endforeach
        </x-ui.list>
      @endif

      <x-ui.card :padding="false" data-test="purchasing-totals">
        <dl class="divide-y divide-pos-border">
          <x-ui.detail :label="__('Total initial price')"><x-ui.initial-price :amount="$purchasing->total_initial_price" :locked="$locked" unlock /></x-ui.detail>
          <x-ui.detail :label="__('Total selling price')" class="font-semibold"><x-ui.money :amount="$purchasing->total_selling_price" /></x-ui.detail>
        </dl>
      </x-ui.card>
    </x-ui.detail-section>

    @if ($this->canDeletePurchasing())
      <x-ui.danger-zone data-test="purchasing-delete"
        wire:click="confirmDelete({{ $recordId }}, {{ \Illuminate\Support\Js::from('#' . $purchasing->number) }})" />
    @endif
  </x-ui.page>

  @if ($canChangeItems)
    <x-ui.sheet name="status" :title="__('Update status')">
      <x-ui.select wire:model="status" :label="__('Status')" :options="$this->statusOptions()" required />
      <x-slot:footer>
        <x-ui.button block wire:click="updateStatus" loading>{{ __('Save') }}</x-ui.button>
      </x-slot:footer>
    </x-ui.sheet>

    <x-ui.sheet name="item" :title="$editingStockId ? __('Edit item') : __('Add item')">
      <form wire:submit="saveItem" id="purchasing-item-form" class="space-y-4">
        <x-ui.product-picker wire:model.live="item.product_id" :selected-label="$this->selectedProduct?->name" scan
          x-on:app-barcode-scanned.window="if (sheet === 'item') $wire.selectProductByCode($event.detail.code)"
          data-test="purchasing-item-product" />
        <x-ui.input wire:model="item.stock" type="number" inputmode="decimal" step="any" min="0" :label="__('Stock')" required />
        @if ($this->expiredEnabled())
          <x-ui.date-input wire:model="item.expired" :label="__('Expired')" />
        @endif
        @if ($locked)
          <x-ui.field :label="__('Initial price')" error="item.initial_price"
            :hint="$editingStockId ? __('The item keeps its initial price.') : __('The product\'s initial price is used.')">
            <x-ui.initial-price :locked="true" unlock data-test="purchasing-item-initial-price-locked" />
          </x-ui.field>
        @else
          <x-ui.money-input wire:model="item.initial_price" :label="__('Initial price')" required />
        @endif
        <x-ui.money-input wire:model="item.selling_price" :label="__('Selling price')" required />
      </form>
      <x-slot:footer>
        <x-ui.button type="submit" form="purchasing-item-form" block loading="saveItem">{{ __('Save') }}</x-ui.button>
      </x-slot:footer>
    </x-ui.sheet>
  @endif

  @if ($locked)
    @include('livewire.app.partials.unlock-initial-price')
  @endif
</div>
