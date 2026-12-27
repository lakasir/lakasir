<?php

namespace App\Models\Tenants;

use App\Traits\BelongsToCompany;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Validation\ValidationException;

/**
 * @mixin IdeHelperPriceUnit
 */
class PriceUnit extends Model
{
    use BelongsToCompany, HasFactory;

    protected $guarded = ['id'];

    protected $attributes = ['stock' => 1];

    /**
     * A sold unit is part of the sale's history, and a unit of size 0 would
     * sell without taking stock.
     */
    public static function booted(): void
    {
        static::saving(function (self $unit): void {
            if ($unit->isDirty('stock') && (float) $unit->stock <= 0) {
                throw ValidationException::withMessages([
                    'stock' => __('The amount in a price unit must be more than zero.'),
                ]);
            }
        });

        static::deleting(function (self $unit): void {
            if ($unit->isInUse()) {
                throw ValidationException::withMessages([
                    'price_unit' => __('This price unit is used in a sale or an open order and cannot be deleted.'),
                ]);
            }
        });
    }

    public function isInUse(): bool
    {
        return SellingDetail::where('price_unit_id', $this->getKey())->exists()
            || CartItem::where('price_unit_id', $this->getKey())->exists();
    }

    /** @return BelongsTo<Product, $this> */
    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }
}
