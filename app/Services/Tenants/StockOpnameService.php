<?php

namespace App\Services\Tenants;

use App\Constants\StockOpnameStatus;
use App\Events\RecalculateEvent;
use App\Models\Tenants\Product;
use App\Models\Tenants\StockOpname;
use App\Models\Tenants\StockOpnameItem;
use App\Services\Tenants\Traits\HasNumber;
use Filament\Notifications\Notification;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class StockOpnameService
{
    use HasNumber;

    protected string $model = StockOpname::class;

    private StockService $stockService;

    public function __construct()
    {
        $this->stockService = new StockService;
    }

    public function create(array $data): StockOpname
    {
        $stockOpname = new StockOpname;
        $stockOpname->fill($data);
        $stockOpname->save();

        return $stockOpname;
    }

    public function update(StockOpname $stockOpname, $data): StockOpname
    {
        $stockOpname->fill($data);
        $stockOpname->save();

        return $stockOpname;
    }

    public function delete(StockOpname $stockOpname): void
    {
        $stockOpname->delete();
    }

    /**
     * Move the opname to a status. Approving applies every counted difference
     * once and as a whole: an opname that is approved already stays as it is,
     * and one that would take more than the stock changes nothing.
     *
     * @throws ValidationException
     */
    public function updateStatus(StockOpname $so, $status)
    {
        DB::transaction(function () use ($so, $status): void {
            $locked = StockOpname::whereKey($so->getKey())->lockForUpdate()->firstOrFail();
            $so->setRawAttributes($locked->getAttributes(), true);

            if ($so->status == StockOpnameStatus::approved) {
                return;
            }

            if ($status == StockOpnameStatus::approved && ! $this->applyItems($so)) {
                return;
            }

            $so->status = $status;
            $so->save();
        });
    }

    private function applyItems(StockOpname $so): bool
    {
        $items = StockOpnameItem::whereBelongsTo($so)->with('product')->get();

        if ($items->isEmpty()) {
            Notification::make()
                ->title(__('Stock Opname Item is required'))
                ->warning()
                ->send();

            return false;
        }

        foreach ($items as $soItem) {
            if ($soItem->missing_stock < 0) {
                Product::whereKey($soItem->product_id)->lockForUpdate()->first();
                $this->stockService->addStock($soItem->product, (float) $soItem->missing_stock * -1);
            } else {
                $this->stockService->reduceStock($soItem->product, (float) $soItem->missing_stock);
            }
        }

        $so->approved_at = now();
        RecalculateEvent::dispatch(Product::whereIn('id', $items->pluck('product_id'))->get(), []);

        return true;
    }
}
