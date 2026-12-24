@php
  $product = $this->product;
  $stats = $this->stats;
  $locked = $this->initialPriceLocked();
  $trashed = $product->trashed();
  $canUpdate = $this->canUpdate();
@endphp
<div>
  <x-ui.top-bar :title="$product->name" :back="route('app.products.index')">
    <x-slot:actions>
      @if ($canUpdate)
        <x-ui.icon-button icon="heroicon-m-pencil-square" :label="__('Edit')"
          :href="route('app.products.edit', ['record' => $recordId])" data-test="product-edit" />
      @endif
      @if (!$trashed)
        <x-ui.icon-button icon="heroicon-m-ellipsis-vertical" :label="__('More actions')" @click="sheet = 'product-actions'"
          data-test="product-more" />
      @endif
    </x-slot:actions>
  </x-ui.top-bar>

  <x-ui.page>
    <x-ui.status-row>
      @if ($trashed)
        <x-ui.status-badge status="deleted" />
      @endif
      <x-ui.status-badge :status="$product->show ? 'active' : 'inactive'" data-test="product-status" />
      @if ($this->enabled(\App\Features\ProductStock::class) && $product->is_non_stock)
        <x-ui.status-badge status="non_stock" />
      @endif
    </x-ui.status-row>

    @if ($product->hero_images !== [])
      <div class="app-scroll-x -mx-4 flex gap-2 overflow-x-auto px-4">
        @foreach ($product->hero_images_url as $url)
          <img src="{{ $url }}" alt="{{ $product->name }}" wire:key="hero-{{ $loop->index }}"
            class="h-40 w-40 shrink-0 border border-pos-border object-cover">
        @endforeach
      </div>
    @endif

    <div class="grid grid-cols-2 gap-2 pos:grid-cols-4">
      @if ($stats['stock'] !== null)
        <x-ui.stat :label="__('Stock')" :value="(float) $stats['stock']" :description="$stats['stock_note']"
          :trend="$stats['stock_note'] ? 'flat' : null" />
      @endif
      <x-ui.stat :label="__('Sold')" :value="(float) $stats['sold']" />
      <x-ui.stat :label="__('Revenue')" :value="\Illuminate\Support\Number::abbreviate($stats['revenue'])" />
      <x-ui.stat :label="__('Discount')" :value="\Illuminate\Support\Number::abbreviate($stats['discount'])" />
    </div>

    <x-ui.card :padding="false">
      <dl class="divide-y divide-pos-border">
        <x-ui.detail :label="__('Name')" :value="$product->name" />
        <x-ui.detail :label="__('Category')" :value="$product->category?->name ?? '—'" />
        <x-ui.detail :label="__('Sku')" :value="$product->sku ?? '—'" />
        <x-ui.detail :label="__('Barcodes')" :value="$product->primaryBarcode->pluck('code')->implode(', ') ?: '—'" />
        <x-ui.detail :label="__('Unit')" :value="$product->unit ?? '—'" />
        @if ($this->enabled(\App\Features\ProductType::class))
          <x-ui.detail :label="__('Type')" :value="__(ucfirst($product->type ?? 'product'))" />
        @endif
        @if ($this->showsInitialPrice())
          <x-ui.detail :label="__('Initial price')">
            @if ($locked)
              <button type="button" class="inline-flex items-center gap-1 text-pos-primary" @click="sheet = 'unlock-initial-price'"
                data-test="unlock-initial-price">
                <x-ui.icon name="heroicon-m-lock-closed" class="h-4 w-4" /> {{ __('Show') }}
              </button>
            @else
              <x-ui.money :amount="$product->initial_price" />
            @endif
          </x-ui.detail>
        @endif
        <x-ui.detail :label="__('Selling price')"><x-ui.money :amount="$product->selling_price" /></x-ui.detail>
        @if ($this->showsInitialPrice() && !$locked)
          <x-ui.detail :label="__('Net profit')"><x-ui.money :amount="$product->net_profit" /></x-ui.detail>
        @endif
      </dl>
    </x-ui.card>

    @if ($trashed && $this->allows('delete product'))
      <x-ui.detail-actions>
        <x-ui.button icon="heroicon-m-arrow-uturn-left" wire:click="restore" loading
          data-test="product-restore">{{ __('Restore') }}</x-ui.button>
      </x-ui.detail-actions>
    @endif

    <x-ui.tabs wire:model.live="tab" :options="$this->tabs()" />

    <div wire:loading.delay wire:target="tab"><x-ui.skeleton variant="list" :count="3" /></div>
    <div wire:loading.remove wire:target="tab">
      @if ($tab === 'stocks')
        @include('livewire.app.products.partials.tab-stocks')
      @elseif ($tab === 'barcodes')
        @include('livewire.app.products.partials.tab-barcodes')
      @elseif ($tab === 'selling-details')
        @include('livewire.app.products.partials.tab-selling-details')
      @elseif ($tab === 'price-units')
        @include('livewire.app.products.partials.tab-price-units')
      @endif
    </div>

    @if ($this->allows('delete product'))
      @if ($trashed)
        <x-ui.danger-zone :label="__('Force delete')" wire:click="confirmForceDelete" data-test="product-force-delete" />
      @else
        <x-ui.danger-zone data-test="product-delete"
          wire:click="confirmDelete({{ $recordId }}, {{ \Illuminate\Support\Js::from($product->name) }})" />
      @endif
    @endif
  </x-ui.page>

  @if (!$trashed)
    <x-ui.sheet name="product-actions" :title="__('More actions')">
      <x-ui.list class="-mx-4 -my-4">
        @if ($canUpdate && $this->enabled(\App\Features\ProductBarcode::class))
          <x-ui.list-item :title="__('Add barcode')" icon="heroicon-o-qr-code" wire:click="openBarcodeSheet" :chevron="false"
            data-test="action-add-barcode" />
        @endif
        @if ($this->canPrintLabel())
          <x-ui.list-item :title="__('Print Label')" icon="heroicon-o-printer"
            :href="route('app.products.label', ['record' => $recordId])" data-test="action-print-label" />
        @endif
        @if ($canUpdate)
          <x-ui.list-item :title="$product->show ? __('Inactivate') : __('Activate')"
            :icon="$product->show ? 'heroicon-o-x-circle' : 'heroicon-o-rocket-launch'" wire:click="toggleShow"
            @click="sheet = null" :chevron="false" data-test="action-toggle-show" />
          @if ($this->enabled(\App\Features\ProductStock::class))
            <x-ui.list-item :title="$product->is_non_stock ? __('Mark as stock') : __('Mark as non stock')"
              :icon="$product->is_non_stock ? 'heroicon-o-archive-box' : 'heroicon-o-archive-box-x-mark'"
              wire:click="toggleNonStock" @click="sheet = null" :chevron="false" data-test="action-toggle-non-stock" />
          @endif
        @endif
      </x-ui.list>
    </x-ui.sheet>
  @endif

  <x-ui.sheet name="product-barcode" :title="__('Add barcode')">
    <form wire:submit="saveBarcode" id="product-barcode-form" class="space-y-4"
      x-data="{ scanning: false }"
      x-on:app-barcode-scanned.window="if (scanning) { $wire.set('barcodeForm.code', $event.detail.code); scanning = false }">
      <x-ui.input wire:model="barcodeForm.code" :label="__('Barcode')" required
        :hint="__('Point the cursor to this input first then scan the barcode')">
        <x-slot:trailing>
          <x-ui.icon-button icon="heroicon-o-qr-code" :label="__('Scan barcode')" @click="scanning = true; $dispatch('app-barcode-scan')" />
        </x-slot:trailing>
      </x-ui.input>
      <x-ui.select wire:model="barcodeForm.type" :label="__('Type')" required :options="[
          'primary' => __('Primary'),
          'secondary' => __('Secondary'),
          'internal' => __('Intern'),
          'supplier' => __('Suplier'),
          'other' => __('Other'),
      ]" />
      <x-ui.input wire:model="barcodeForm.description" :label="__('Description')" :placeholder="__('Optional barcode description')" />
      <x-ui.toggle wire:model="barcodeForm.is_active" :label="__('Active')"
        :description="__('An inactive barcode is not found by the POS scanner.')" />
    </form>
    <x-slot:footer>
      <x-ui.button type="submit" form="product-barcode-form" block loading="saveBarcode">{{ __('Save') }}</x-ui.button>
    </x-slot:footer>
  </x-ui.sheet>

  <x-ui.sheet name="product-stock" :title="filled($stockForm['id'] ?? null) ? __('Edit stock') : __('Add stock')">
    <form wire:submit="saveStock" id="product-stock-form" class="space-y-4">
      <x-ui.select wire:model="stockForm.type" :label="__('Type')" required
        :options="collect(\App\Constants\StockType::all()->keys())->mapWithKeys(fn ($type) => [$type => __(ucfirst($type))])->all()" />
      <x-ui.input wire:model="stockForm.stock" type="number" inputmode="decimal" step="any" :label="__('Stock')" />
      @if ($this->enabled(\App\Features\ProductExpired::class))
        <x-ui.date-input wire:model="stockForm.expired" :label="__('Expired')" />
      @endif
      <x-ui.money-input wire:model="stockForm.initial_price" :label="__('Initial price')" required />
      <x-ui.money-input wire:model="stockForm.selling_price" :label="__('Selling price')" required />
    </form>
    <x-slot:footer>
      <x-ui.button type="submit" form="product-stock-form" block loading="saveStock">{{ __('Save') }}</x-ui.button>
    </x-slot:footer>
  </x-ui.sheet>

  <x-ui.sheet name="product-price-unit" :title="filled($priceUnitForm['id'] ?? null) ? __('Edit price unit') : __('New price unit')">
    <form wire:submit="savePriceUnit" id="product-price-unit-form" class="space-y-4">
      @if ($this->enabled(\App\Features\ProductStock::class))
        <x-ui.input wire:model="priceUnitForm.stock" type="number" inputmode="decimal" step="any" :label="__('Stock')" required
          :hint="__('Amount that sold or that filled in unit')" />
      @endif
      <x-ui.input wire:model="priceUnitForm.unit" :label="__('Unit')" required :placeholder="__('Meter(m), Box or what you want')" />
      <x-ui.money-input wire:model="priceUnitForm.selling_price" :label="__('Selling price')" required />
    </form>
    <x-slot:footer>
      <x-ui.button type="submit" form="product-price-unit-form" block loading="savePriceUnit">{{ __('Save') }}</x-ui.button>
    </x-slot:footer>
  </x-ui.sheet>

  @include('livewire.app.partials.unlock-initial-price')
</div>
