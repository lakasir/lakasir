<?php

namespace App\Models\Tenants;

use App\Traits\BelongsToCompany;
use Illuminate\Database\Eloquent\Builder;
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

    /**
     * paid, partly_paid or unpaid, by what is left of the debt.
     */
    public function paymentStatus(): string
    {
        return match (true) {
            $this->rest_receivable <= 0 => 'paid',
            $this->rest_receivable < $this->total_receivable => 'partly_paid',
            default => 'unpaid',
        };
    }

    /**
     * @param  Builder<self>  $query
     */
    public function scopeWithPaymentStatus(Builder $query, string $status): void
    {
        match ($status) {
            'paid' => $query->where('rest_receivable', '<=', 0),
            'partly_paid' => $query->where('rest_receivable', '>', 0)->whereColumn('rest_receivable', '<', 'total_receivable'),
            default => $query->where('rest_receivable', '>', 0)->whereColumn('rest_receivable', '>=', 'total_receivable'),
        };
    }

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
