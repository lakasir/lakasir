<?php

namespace App\Services\MobileApp;

use App\Constants\PurchasingStatus;
use App\Constants\StockOpnameStatus;
use App\Models\Tenants\Product;
use App\Models\Tenants\Stock;
use App\Models\Tenants\StockOpnameItem;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/**
 * The product's stock timeline, newest first, read from the records that
 * already move its stock: manual stock entries (ready batches without a
 * purchasing), purchasing batches and approved stock opname items. It only
 * reads; stock, batch selling and reports keep using the batches as before.
 */
class ProductStockHistory
{
    public const MANUAL = 'manual';

    public const PURCHASE = 'purchase';

    public const OPNAME = 'opname';

    /**
     * @return array<int, string>
     */
    public static function kinds(): array
    {
        return [
            self::MANUAL,
            self::PURCHASE,
            self::OPNAME,
        ];
    }

    /**
     * At most $limit entries of the given kind (all kinds when null), each:
     * key, kind, at (Carbon), qty (signed change), pending, stock (manual and
     * purchase batches), reference, reference_id, status, supplier, user, opname
     * counts (current_stock, actual_stock).
     *
     * @return Collection<int, array<string, mixed>>
     */
    public function entries(Product $product, ?string $kind = null, int $limit = 20): Collection
    {
        $kinds = in_array($kind, self::kinds(), true) ? [$kind] : self::kinds();

        return collect()
            ->merge(in_array(self::MANUAL, $kinds, true) ? $this->manual($product, $limit) : [])
            ->merge(in_array(self::PURCHASE, $kinds, true) ? $this->purchases($product, $limit) : [])
            ->merge(in_array(self::OPNAME, $kinds, true) ? $this->opnames($product, $limit) : [])
            ->sort(fn (array $a, array $b) => [
                $b['at']->getTimestamp(),
                $b['order'],
            ] <=> [
                $a['at']->getTimestamp(),
                $a['order'],
            ])
            ->take($limit)
            ->values();
    }

    /**
     * @return Collection<int, array<string, mixed>>
     */
    private function manual(Product $product, int $limit): Collection
    {
        return $product->stocks()
            ->whereNull('purchasing_id')
            ->latest()
            ->latest('id')
            ->limit($limit)
            ->get()
            ->map(fn (Stock $stock) => $this->entry(self::MANUAL, $stock->id, $stock->created_at ?? $stock->date, [
                'qty' => (float) $stock->init_stock,
                'stock' => $stock,
            ]));
    }

    /**
     * @return Collection<int, array<string, mixed>>
     */
    private function purchases(Product $product, int $limit): Collection
    {
        return Stock::query()
            ->where('stocks.product_id', $product->id)
            ->whereNotNull('stocks.purchasing_id')
            ->join('purchasings', 'purchasings.id', '=', 'stocks.purchasing_id')
            ->leftJoin('suppliers', 'suppliers.id', '=', 'purchasings.supplier_id')
            ->leftJoin('users', 'users.id', '=', 'purchasings.user_id')
            ->select('stocks.*', 'purchasings.number as purchasing_number', 'purchasings.status as purchasing_status')
            ->addSelect('suppliers.name as supplier_name', 'users.name as user_name', 'users.email as user_email')
            ->selectRaw('coalesce(purchasings.approved_at, stocks.created_at) as moved_at')
            ->orderByDesc('moved_at')
            ->orderByDesc('stocks.id')
            ->limit($limit)
            ->get()
            ->map(fn (Stock $stock) => $this->entry(self::PURCHASE, $stock->id, $stock->getAttribute('moved_at'), [
                'qty' => (float) $stock->init_stock,
                'pending' => ! $stock->is_ready || $stock->getAttribute('purchasing_status') !== PurchasingStatus::approved,
                'stock' => $stock,
                'reference' => $stock->getAttribute('purchasing_number'),
                'reference_id' => $stock->purchasing_id,
                'status' => $stock->getAttribute('purchasing_status'),
                'supplier' => $stock->getAttribute('supplier_name'),
                'user' => $stock->getAttribute('user_name') ?: $stock->getAttribute('user_email'),
            ]));
    }

    /**
     * An approved item moved the stock by -missing_stock (StockOpnameService::updateStatus()).
     *
     * @return Collection<int, array<string, mixed>>
     */
    private function opnames(Product $product, int $limit): Collection
    {
        return StockOpnameItem::query()
            ->where('stock_opname_items.product_id', $product->id)
            ->join('stock_opnames', 'stock_opnames.id', '=', 'stock_opname_items.stock_opname_id')
            ->where('stock_opnames.status', StockOpnameStatus::approved)
            ->leftJoin('users', 'users.id', '=', 'stock_opnames.user_id')
            ->select('stock_opname_items.*', 'stock_opnames.number as opname_number', 'stock_opnames.pic')
            ->addSelect('users.name as user_name', 'users.email as user_email')
            ->selectRaw('coalesce(stock_opnames.approved_at, stock_opnames.date) as moved_at')
            ->orderByDesc('moved_at')
            ->orderByDesc('stock_opname_items.id')
            ->limit($limit)
            ->get()
            ->map(fn (StockOpnameItem $item) => $this->entry(self::OPNAME, $item->id, $item->getAttribute('moved_at'), [
                'qty' => -1 * (float) $item->missing_stock,
                'reference' => $item->getAttribute('opname_number'),
                'reference_id' => $item->stock_opname_id,
                'status' => StockOpnameStatus::approved,
                'user' => $item->getAttribute('user_name') ?: ($item->getAttribute('pic') ?: $item->getAttribute('user_email')),
                'current_stock' => (float) $item->current_stock,
                'actual_stock' => (float) $item->actual_stock,
            ]));
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    private function entry(string $kind, int $id, mixed $at, array $data): array
    {
        return array_merge([
            'key' => $kind.'-'.$id,
            'kind' => $kind,
            'at' => $at ? Carbon::parse($at) : Carbon::createFromTimestamp(0),
            'order' => $id,
            'qty' => 0.0,
            'pending' => false,
            'stock' => null,
            'reference' => null,
            'reference_id' => null,
            'status' => null,
            'supplier' => null,
            'user' => null,
            'current_stock' => null,
            'actual_stock' => null,
        ], $data);
    }
}
