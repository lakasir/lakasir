<?php

namespace App\Services\Tenants;

use App\Models\Tenants\Product;
use App\Models\Tenants\Profile;
use App\Models\Tenants\Purchasing;
use App\Models\Tenants\Setting;
use App\Models\Tenants\Stock;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class StockService
{
    /**
     * The batch the sale (or a restock) works on: the newest one for the
     * "normal" selling method, otherwise the first batch the method sells from.
     */
    private function adjustStockPrepare(Product $product): ?Stock
    {
        if (Setting::get('selling_method', config('setting.selling_method')) == 'normal') {
            /** @var Stock $lastStock */
            $lastStock = $product
                ->stocks()
                ->where('type', 'in')
                ->where('stock', '>', 0)
                ->newestFirst()
                ->first();
        } else {
            /** @var Stock $lastStock */
            $lastStock = $product->stockLatestCalculateIn()->first();
        }

        return $lastStock;
    }

    public function addStock(Product $product, float $qty): void
    {
        $lastStock = $this->adjustStockPrepare($product);

        if (! $lastStock) {
            $product->increment('stock', $qty);
            $lastStock = $this->newestBatch($product);
        }

        if ($lastStock) {
            $lastStock->increment('stock', $qty);

            return;
        }

        $this->create([
            'product_id' => $product->getKey(),
            'stock' => (float) Product::whereKey($product->getKey())->value('stock'),
            'initial_price' => $product->initial_price,
            'selling_price' => $product->selling_price,
            'is_ready' => true,
        ]);
    }

    /**
     * Write an edited product price to the batch the product sells from: a
     * recalculation reads the price back from that batch. A sold-out product
     * uses its newest batch, the one addStock() refills.
     *
     * What a purchase cost and was priced at is history: on its batch only the
     * price it sells for now changes, and an edited cost is not stored.
     *
     * An edited selling price counts for every batch on the shelf, so it stays
     * when the first one sells out. A recalculation only copies the price of
     * the first batch and leaves the others alone.
     *
     * @param  array<string, mixed>  $prices  initial_price and/or selling_price
     */
    public function updateActivePrice(Product $product, array $prices): void
    {
        $batch = $product->stockLatestCalculateIn()->first() ?? $this->newestBatch($product);

        if ($batch === null) {
            return;
        }

        $price = isset($prices['selling_price']) ? (float) $prices['selling_price'] : null;
        $edited = $price !== null && $price !== (float) $batch->currentSellingPrice();

        if ($batch->purchasing_id === null) {
            $batch->update(Arr::only($prices, ['initial_price']));
        }

        if (! $edited) {
            return;
        }

        $product->stocks()
            ->where('type', 'in')
            ->where(fn (Builder $query) => $query->where('stock', '>', 0)->orWhere('id', $batch->getKey()))
            ->get()
            ->each(fn (Stock $stock) => $stock->update($stock->purchasing_id === null
                ? ['selling_price' => $price]
                : ['active_selling_price' => $price === (float) $stock->selling_price ? null : $price]));
    }

    private function newestBatch(Product $product): ?Stock
    {
        /** @var ?Stock $batch */
        $batch = $product->stocks()->where('type', 'in')->orderByDesc('created_at')->orderByDesc('id')->first();

        return $batch;
    }

    /**
     * Take $qty out of the product's batches.
     *
     * Inside a transaction the product row and its batches are locked and the
     * whole quantity is checked before anything is written, so two cashiers
     * selling the last unit cannot both succeed; a sale that no longer fits
     * throws a validation error and its transaction rolls back.
     *
     * Returns what the taken units cost: each batch has its own cost, and
     * units without a batch cost what the product costs.
     *
     * @throws ValidationException
     */
    public function reduceStock(Product $product, float $qty): float
    {
        $qty = (float) $qty;

        // Nothing to take: a service or a non-stock product.
        if (! $product->tracksStock()) {
            return (float) $product->initial_price * $qty;
        }

        if (DB::transactionLevel() === 0) {
            // Nothing to lock against: behave as before, one batch at a time.
            return $this->reduceUnlocked($product, $qty);
        }

        /** @var Product $locked */
        $locked = Product::whereKey($product->id)->lockForUpdate()->firstOrFail();
        $batches = $this->sellingOrder($locked)->lockForUpdate()->get();

        if ($batches->isEmpty()) {
            // A shop that sells without batches keeps its stock on the product.
            if ((float) $locked->stock < $qty) {
                throw ValidationException::withMessages([
                    'products' => __('The stock of product less than from you request.'),
                ]);
            }
            $locked->stock = (float) $locked->stock - $qty;
            $locked->save();

            return (float) $locked->initial_price * $qty;
        }

        if ($batches->sum(fn (Stock $batch) => (float) $batch->stock) < $qty) {
            throw ValidationException::withMessages([
                'products' => __('The stock of product less than from you request.'),
            ]);
        }

        $remaining = $qty;
        $cost = 0.0;
        foreach ($batches as $batch) {
            if ($remaining <= 0) {
                break;
            }
            $take = min($remaining, (float) $batch->stock);
            $batch->stock = (float) $batch->stock - $take;
            $batch->save();
            $remaining -= $take;
            $cost += $take * (float) $batch->initial_price;
        }

        return $cost;
    }

    public function costOf(Product $product, float $qty): float
    {
        $remaining = $qty;
        $cost = 0.0;
        $batches = $product->tracksStock() ? $this->sellingOrder($product)->get() : [];

        foreach ($batches as $batch) {
            $take = min($remaining, (float) $batch->stock);
            $remaining -= $take;
            $cost += $take * (float) $batch->initial_price;
        }

        return $cost + $remaining * (float) $product->initial_price;
    }

    /**
     * @return HasMany<Stock, Product>
     */
    private function sellingOrder(Product $product): HasMany
    {
        $method = Setting::get('selling_method', config('setting.selling_method'));

        /** @var HasMany<Stock, Product> $stocks */
        $stocks = $product->stocks();

        return $stocks
            ->where('type', 'in')
            ->where('stock', '>', 0)
            ->when(
                $method === 'normal',
                fn ($query) => $query->newestFirst(),
                fn ($query) => $method === 'lifo'
                    ? $query->orderByDesc('created_at')->orderByDesc('id')
                    : $query->orderBy('created_at')->orderBy('id'),
            );
    }

    /**
     * The unlocked path: consume batch by batch, then the product's own stock.
     */
    private function reduceUnlocked(Product $product, float $qty): float
    {
        $remaining = $qty;
        $cost = 0.0;

        while ($remaining > 0) {
            $lastStock = $this->adjustStockPrepare($product);
            if (! $lastStock) {
                $product->stock = $product->stock - $remaining;
                $product->save();

                return $cost + $remaining * (float) $product->initial_price;
            }
            $take = min($remaining, (float) $lastStock->stock);
            $lastStock->stock = (float) $lastStock->stock - $take;
            $lastStock->save();
            $remaining -= $take;
            $cost += $take * (float) $lastStock->initial_price;
        }

        return $cost;
    }

    public function create(array $data, ?Purchasing $purchasing = null): Stock
    {
        $data['stock'] = $data['stock'] ?? 0;
        $data['date'] = $data['date'] ?? now(Profile::currentTimezone())->toDateString();
        $stock = new Stock;
        $data['init_stock'] = $data['stock'];
        $stock->fill($data);
        $stock->product()->associate(Product::find($data['product_id']));
        if ($purchasing) {
            $stock->purchasing()->associate($purchasing);
        }
        $stock->save();

        return $stock;
    }

    /**
     * Edit a stock entry. $data['stock'] is the quantity the user wants to see
     * instead of $shownStock, the quantity on their screen (by default the one
     * $stock was loaded with). Only that difference is added, to the row as it
     * is now, so sales made in the meantime are kept.
     *
     * @param  array<string, mixed>  $data
     *
     * @throws ValidationException when more was sold than the correction leaves
     */
    public function update(Stock $stock, array $data, ?Purchasing $purchasing = null, ?float $shownStock = null): void
    {
        $shownStock ??= (float) $stock->getOriginal('stock');
        $change = is_numeric($data['stock'] ?? null) ? (float) $data['stock'] - $shownStock : 0.0;

        DB::transaction(function () use ($stock, $data, $purchasing, $change): void {
            Product::whereKey($stock->product_id)->lockForUpdate()->first();
            $locked = Stock::whereKey($stock->getKey())->lockForUpdate()->firstOrFail();
            $locked->fill(Arr::except($data, ['stock', 'init_stock', 'product_id']));

            if (isset($data['product_id']) && (int) $data['product_id'] !== (int) $locked->product_id) {
                $locked->product()->associate(Product::findOrFail($data['product_id']));
            }

            if ($change !== 0.0) {
                $locked->stock = (float) $locked->stock + $change;
                $locked->init_stock = (float) $locked->init_stock + $change;

                if ($locked->stock < 0) {
                    throw ValidationException::withMessages([
                        'stock' => __('The stock cannot be less than zero.'),
                    ]);
                }
            }

            if ($purchasing) {
                $locked->purchasing()->associate($purchasing);
            }

            $locked->save();
            $stock->setRawAttributes($locked->getAttributes(), true);
            $stock->unsetRelation('product');
        });
    }
}
