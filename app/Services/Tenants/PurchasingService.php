<?php

namespace App\Services\Tenants;

use App\Constants\PurchasingStatus;
use App\Events\RecalculateEvent;
use App\Models\Tenants\Product;
use App\Models\Tenants\Purchasing;
use App\Models\Tenants\Stock;
use App\Services\Tenants\Traits\HasNumber;
use Filament\Notifications\Notification;
use Illuminate\Support\Facades\DB;

class PurchasingService
{
    use HasNumber;

    protected $model = Purchasing::class;

    private StockService $stockService;

    public function __construct()
    {
        $this->stockService = new StockService;
    }

    public function create(array $data): Purchasing
    {
        $data['total_initial_price'] = 0;
        $data['total_selling_price'] = 0;
        $purchasing = Purchasing::create($data);

        return $purchasing;
    }

    public function update(mixed $id, $data): Purchasing
    {
        $purchasing = Purchasing::find($id);
        $purchasing->update($data);

        return $purchasing;
    }

    public function getUpdatedPrice(Purchasing $purchasing): array
    {
        $total_initial_price = 0;
        $total_selling_price = 0;
        $purchasing->stocks->each(
            function (Stock $stock) use (&$total_initial_price, &$total_selling_price) {
                $total_initial_price += $stock->initial_price * $stock->stock;
                $total_selling_price += $stock->selling_price * $stock->stock;
            }
        );

        return [
            'total_initial_price' => $total_initial_price,
            'total_selling_price' => $total_selling_price,
        ];
    }

    /**
     * Move the purchasing to a status. An approved one is final: a second
     * approval or a stale page changes nothing.
     */
    public function updateStatus(Purchasing $purchasing, $status): void
    {
        if ($purchasing->stocks->isEmpty()) {
            Notification::make()
                ->title(__('Stocks is empty'))
                ->warning()
                ->send();

            return;
        }

        $updated = DB::transaction(function () use ($purchasing, $status): bool {
            $locked = Purchasing::whereKey($purchasing->getKey())->lockForUpdate()->firstOrFail();
            $purchasing->setRawAttributes($locked->getAttributes(), true);

            if ($purchasing->status === PurchasingStatus::approved) {
                return false;
            }

            $purchasing->status = $status;
            if ($status == PurchasingStatus::approved) {
                $purchasing->approved_at = now();
                foreach ($purchasing->stocks as $stock) {
                    $stock->is_ready = true;
                    $stock->save();
                }
                $products = Product::whereIn('id', $purchasing->stocks()->pluck('product_id'))->get();
                RecalculateEvent::dispatch($products, []);
            }
            $purchasing->save();

            return true;
        });

        if (! $updated) {
            return;
        }

        Notification::make('success')
            ->title(__('Status updated'))
            ->success()
            ->send();
    }
}
