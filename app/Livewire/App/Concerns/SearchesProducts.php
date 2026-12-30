<?php

namespace App\Livewire\App\Concerns;

use App\Models\Tenants\Product;
use Livewire\Attributes\Renderless;

/**
 * Server search behind <x-ui.product-picker>: name, SKU or an active barcode, 20 rows of
 * {value, label, description: "SKU · price", image}. Override productOptionPrice() to show another price
 * and authorizeProductSearch() when only some users of the screen may search.
 */
trait SearchesProducts
{
    /**
     * @return array<int, array{value: int, label: string, description: string, image: ?string}>
     */
    #[Renderless]
    public function searchProducts(string $query = ''): array
    {
        $this->authorizeProductSearch();

        return Product::query()
            ->matchingSearch(trim($query))
            ->orderBy('name')
            ->limit(20)
            ->get()
            ->map(fn (Product $product) => $this->productOption($product))
            ->all();
    }

    protected function authorizeProductSearch(): void {}

    /**
     * @return array{value: int, label: string, description: string, image: ?string}
     */
    protected function productOption(Product $product): array
    {
        return [
            'value' => $product->getKey(),
            'label' => $product->name,
            'description' => collect([
                $product->sku,
                $this->productOptionPrice($product),
            ])->filter()->implode(' · '),
            'image' => $product->hero_image,
        ];
    }

    protected function productOptionPrice(Product $product): ?string
    {
        return price_format((float) $product->selling_price);
    }
}
