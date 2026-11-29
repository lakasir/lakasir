<?php

namespace App\Models\Tenants;

use App\Traits\BelongsToCompany;
use App\Traits\UseTimezoneAwareQuery;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * @mixin IdeHelperSelling
 *
 * @property-read float $grand_total_price
 */
class Selling extends Model
{
    use BelongsToCompany, HasFactory, UseTimezoneAwareQuery;

    protected $guarded = ['id', 'friend_price', 'code', 'user_id', 'is_paid', 'cash_drawer_id'];

    protected $appends = [
        'grand_total_price',
    ];

    public function sellingDetails(): HasMany
    {
        return $this->hasMany(SellingDetail::class);
    }

    public function paymentMethod(): BelongsTo
    {
        return $this->belongsTo(PaymentMethod::class);
    }

    public function member(): BelongsTo
    {
        return $this->belongsTo(Member::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function cashDrawer(): BelongsTo
    {
        return $this->belongsTo(CashDrawer::class);
    }

    public function scopeIsPaid(Builder $builder): Builder
    {
        return $builder->where('is_paid', true);
    }

    public function scopeIsNotPaid(Builder $builder): Builder
    {
        return $builder->where('is_paid', false);
    }

    public function grandTotalPrice(): Attribute
    {
        return Attribute::make(get: fn () => $this->total_price - $this->total_discount_per_item - $this->discount_price);
    }

    public function table(): BelongsTo
    {
        return $this->belongsTo(Table::class);
    }
}
