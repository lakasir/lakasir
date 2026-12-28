<?php

namespace App\Models\Tenants;

use App\Traits\BelongsToCompany;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasManyThrough;

/**
 * @mixin IdeHelperCategory
 */
class Category extends Model
{
    use BelongsToCompany, HasFactory;

    protected $guarded = ['id'];

    public function products(): HasMany
    {
        return $this->hasMany(Product::class, 'category_id');
    }

    public function sellingDetails(): HasManyThrough
    {
        return $this->hasManyThrough(SellingDetail::class, Product::class, 'category_id', 'product_id');
    }

    public function paidSellingDetails(): HasManyThrough
    {
        return $this->sellingDetails()->whereHas('selling', fn (Builder $query): Builder => $query->where('is_paid', true));
    }

    /**
     * How many units were sold, not how many times.
     */
    public function soldCount(): float
    {
        return (float) (array_key_exists('sold_count', $this->attributes)
            ? $this->attributes['sold_count']
            : $this->paidSellingDetails()->sum('qty'));
    }
}
