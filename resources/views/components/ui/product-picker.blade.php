{{--
  The product field of every sheet / form outside the POS catalog (purchasing items, stock opname items): a square
  <x-ui.combobox> with search icon, server search (screen uses App\Livewire\App\Concerns\SearchesProducts),
  rows with image + name + "SKU · price", optional QR button. Bind the product id with wire:model(.live).
  <x-ui.product-picker wire:model.live="item.product_id" :selected-label="$this->selectedProduct?->name" scan
    x-on:app-barcode-scanned.window="if (sheet === 'item') $wire.selectProductByCode($event.detail.code)" />
  Props: label (default Product), selected-label, scan, required (default true), placeholder, search (default
  searchProducts), empty-text. Other attributes go on the combobox.
--}}
@props([
    'label' => null,
    'selectedLabel' => null,
    'scan' => false,
    'required' => true,
    'placeholder' => null,
    'search' => 'searchProducts',
    'emptyText' => null,
])
<x-ui.combobox {{ $attributes }} :label="$label ?? __('Product')" :required="$required" :search="$search"
  :selected-label="$selectedLabel" :scan="$scan" :placeholder="$placeholder ?? __('Search name, SKU or barcode')"
  :empty-text="$emptyText ?? __('Product not found')" data-product-picker />
