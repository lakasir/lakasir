{{--
  The product field of every sheet / form outside the POS catalog (purchasing items, stock opname items): a square
  <x-ui.combobox> with search icon, server search (screen uses App\Livewire\App\Concerns\SearchesProducts),
  rows with image + name + "SKU · price", optional QR button. Bind the product id with wire:model(.live).
  <x-ui.product-picker wire:model.live="item.product_id" :selected-label="$this->selectedProduct?->name" scan
    x-on:app-barcode-scanned.window="if (sheet === 'item') $wire.selectProductByCode($event.detail.code)" />
  Props: selected-label, scan. Other attributes go on the combobox.
--}}
@props([
    'selectedLabel' => null,
    'scan' => false,
])
<x-ui.combobox {{ $attributes }} :label="__('Product')" required search="searchProducts"
  :selected-label="$selectedLabel" :scan="$scan" :placeholder="__('Search name, SKU or barcode')"
  :empty-text="__('Product not found')" data-product-picker />
