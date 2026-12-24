<div>
  <x-ui.top-bar :title="$this->isEditing() ? __('Edit product') : __('New product')"
    :back="$this->isEditing() ? route('app.products.show', ['record' => $recordId]) : route('app.products.index')" />

  <form wire:submit="save">
    <x-ui.page>
      <x-ui.card>
        <x-ui.image-picker multiple wire:model="photos" :label="__('Photos')" :current="$this->savedImages()" remove="removeImage" />
      </x-ui.card>

      <x-ui.input wire:model="form.name" :label="__('Name')" required data-test="product-name" />

      <div class="space-y-1">
        <x-ui.select wire:model="form.category_id" :label="__('Category')" :options="$this->categories" :placeholder="__('Choose')"
          required data-test="product-category" />
        @if ($this->allows('create category'))
          <x-ui.button variant="ghost" size="sm" icon="heroicon-m-plus" @click="sheet = 'new-category'"
            data-test="product-new-category">{{ __('New category') }}</x-ui.button>
        @endif
      </div>

      @if ($this->enabled(\App\Features\ProductSku::class))
        <x-ui.input wire:model="form.sku" :label="__('Sku')" :hint="__('Leave it blank to auto generate')" />
      @endif

      <x-ui.input wire:model="form.unit" :label="__('Unit')" required :placeholder="__('Pcs, Box, Kg')" />

      @if (!$this->isEditing() && $this->enabled(\App\Features\ProductStock::class))
        <x-ui.input wire:model="form.stock" type="number" inputmode="decimal" step="any" :label="__('Stock')"
          :required="!$this->stockDisabled()" :disabled="$this->stockDisabled()" />
      @endif

      @if (!$this->isEditing() && $this->enabled(\App\Features\ProductExpired::class))
        <x-ui.date-input wire:model="form.expired" :label="__('Expired')" required />
      @endif

      @if ($this->enabled(\App\Features\ProductInitialPrice::class))
        @if ($this->showsInitialPrice())
          <x-ui.money-input wire:model="form.initial_price" :label="__('Initial price')" required />
        @else
          <x-ui.field :label="__('Initial price')">
            <x-ui.button variant="secondary" block icon="heroicon-m-lock-closed" @click="sheet = 'unlock-initial-price'"
              data-test="unlock-initial-price">{{ __('Show initial price') }}</x-ui.button>
          </x-ui.field>
        @endif
      @endif

      <x-ui.money-input wire:model="form.selling_price" :label="__('Selling price')" required data-test="product-selling-price" />

      @if ($this->enabled(\App\Features\ProductType::class))
        <x-ui.select wire:model.live="form.type" :label="__('Type')"
          :options="['product' => __('Product'), 'service' => __('Service')]" required />
      @endif

      @if ($this->enabled(\App\Features\ProductStock::class))
        <x-ui.toggle wire:model.live="form.is_non_stock" :label="__('Non stock')"
          :description="__('Selling it does not take anything from the stock')" />
      @endif

      @if ($this->enabled(\App\Features\ProductBarcode::class))
        <section class="space-y-2" x-data="{ target: null }"
          x-on:app-barcode-scanned.window="if (target !== null) { $wire.set('form.barcodes.' + target + '.code', $event.detail.code); target = null }">
          <x-ui.section-header :title="__('Barcodes')" />
          @foreach ($form['barcodes'] ?? [] as $index => $barcode)
            <x-ui.card wire:key="barcode-row-{{ $index }}">
              <div class="space-y-3">
                <x-ui.input wire:model="form.barcodes.{{ $index }}.code" :label="__('Barcode')" required
                  :hint="__('Point the cursor to this input first then scan the barcode')" data-test="barcode-code-{{ $index }}">
                  <x-slot:trailing>
                    <x-ui.icon-button icon="heroicon-o-qr-code" :label="__('Scan barcode')"
                      @click="target = {{ $index }}; $dispatch('app-barcode-scan')" />
                  </x-slot:trailing>
                </x-ui.input>
                <x-ui.select wire:model="form.barcodes.{{ $index }}.type" :label="__('Type')" :options="$this->barcodeTypes()" required />
                <x-ui.input wire:model="form.barcodes.{{ $index }}.description" :label="__('Description')"
                  :placeholder="__('Optional barcode description')" />
                <div class="flex items-center gap-2">
                  <div class="min-w-0 flex-1">
                    <x-ui.toggle wire:model="form.barcodes.{{ $index }}.is_active" :label="__('Active')" />
                  </div>
                  <x-ui.icon-button icon="heroicon-m-trash" variant="danger" :label="__('Remove')"
                    wire:click="removeBarcode({{ $index }})" />
                </div>
              </div>
            </x-ui.card>
          @endforeach
          <x-ui.button variant="secondary" block icon="heroicon-m-plus" wire:click="addBarcode" data-test="add-barcode-row">
            {{ __('Add barcode') }}
          </x-ui.button>
        </section>
      @endif

      <x-ui.action-bar>
        <x-ui.button type="submit" block loading="save" data-test="product-save">{{ __('Save') }}</x-ui.button>
      </x-ui.action-bar>
    </x-ui.page>
  </form>

  @if ($this->allows('create category'))
    <x-ui.sheet name="new-category" :title="__('New category')">
      <form wire:submit="createCategory" id="new-category-form">
        <x-ui.input wire:model="newCategoryName" :label="__('Name')" required />
      </form>
      <x-slot:footer>
        <x-ui.button type="submit" form="new-category-form" block loading="createCategory">{{ __('Save') }}</x-ui.button>
      </x-slot:footer>
    </x-ui.sheet>
  @endif

  @include('livewire.app.partials.unlock-initial-price')
</div>
