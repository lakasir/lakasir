<?php

namespace App\Models\Tenants;

use App\Traits\BelongsToCompany;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * @mixin IdeHelperReceivable
 */
class Receivable extends Model
{
    use BelongsToCompany, HasFactory;

    protected $guarded = ['id'];

    public function member(): BelongsTo
    {
        return $this->belongsTo(Member::class);
    }

    /** @return BelongsTo<Selling, $this> */
    public function selling(): BelongsTo
    {
        return $this->belongsTo(Selling::class);
    }

    /** @return HasMany<ReceivableItem, $this> */
    public function receivableItems(): HasMany
    {
        return $this->hasMany(ReceivableItem::class);
    }

    public function receivablePayments(): HasMany
    {
        return $this->hasMany(ReceivablePayment::class);
    }
}
