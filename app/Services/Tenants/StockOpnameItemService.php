<?php

namespace App\Services\Tenants;

use App\Models\Tenants\Product;
use App\Models\Tenants\StockOpname;
use App\Models\Tenants\StockOpnameItem;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;

class StockOpnameItemService
{
    /**
     * Store a count. A product has one row per opname, so counting it again
     * replaces its earlier count.
     *
     * @param  array<string, mixed>  $data
     */
    public function record(StockOpname $stockOpname, array $data): StockOpnameItem
    {
        /** @var StockOpnameItem $item */
        $item = $stockOpname->stockOpnameItems()->firstOrNew(['product_id' => $data['product_id']]);
        $this->fill($item, $data);
        $this->count($item);

        return $item;
    }

    /**
     * Edit a count. Another quantity or product is a recount; editing only the
     * reason or the photo keeps the stock the count was compared with. Moving
     * the row to a product that already has one replaces that count.
     *
     * @param  array<string, mixed>  $data
     */
    public function update(StockOpnameItem $soi, array $data): void
    {
        $this->fill($soi, $data);

        if ($soi->isDirty(['product_id', 'actual_stock'])) {
            $this->count($soi);

            return;
        }

        $soi->save();
    }

    public function updateStatus(StockOpnameItem $soi, string $status) {}

    /**
     * @param  array<string, mixed>  $data
     */
    private function fill(StockOpnameItem $item, array $data): void
    {
        $item->fill(Arr::except($data, ['current_stock', 'missing_stock']));
        $item->actual_stock = (float) $item->actual_stock;
    }

    /**
     * Compare the count with the stock at this moment. Approval applies the
     * difference to the stock of that later moment, so a stock read before the
     * count would subtract the sales in between a second time.
     */
    private function count(StockOpnameItem $item): void
    {
        DB::transaction(function () use ($item): void {
            $product = Product::whereKey($item->product_id)->lockForUpdate()->firstOrFail();
            $item->current_stock = (float) $product->stock;
            $item->missing_stock = $item->current_stock - $item->actual_stock;
            $item->save();

            StockOpnameItem::where('stock_opname_id', $item->stock_opname_id)
                ->where('product_id', $item->product_id)
                ->whereKeyNot($item->getKey())
                ->delete();
        });
    }
}
