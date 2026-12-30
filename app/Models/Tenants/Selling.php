<?php

namespace App\Models\Tenants;

use App\Enums\SalesChannel;
use App\Traits\BelongsToCompany;
use App\Traits\UseTimezoneAwareQuery;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

/**
 * @mixin IdeHelperSelling
 *
 * @property-read float $grand_total_price
 * @property-read float $net_total_price
 * @property-read ?SalesChannel $channel
 */
class Selling extends Model
{
    use BelongsToCompany, HasFactory, UseTimezoneAwareQuery;

    protected $guarded = ['id', 'friend_price', 'code', 'user_id', 'is_paid', 'cash_drawer_id'];

    protected $appends = [
        'grand_total_price',
        'net_total_price',
    ];

    protected $casts = [
        'channel' => SalesChannel::class,
        'fee' => 'float',
        'fee_percent' => 'float',
    ];

    public function sellingDetails(): HasMany
    {
        return $this->hasMany(SellingDetail::class);
    }

    /** @return BelongsTo<PaymentMethod, $this> */
    public function paymentMethod(): BelongsTo
    {
        return $this->belongsTo(PaymentMethod::class)->withTrashed();
    }

    /** @return BelongsTo<Member, $this> */
    public function member(): BelongsTo
    {
        return $this->belongsTo(Member::class);
    }

    /** @return BelongsTo<User, $this> */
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

    /**
     * Sales made from $start up to, not including, $end. The day of a sale is
     * the day it was made, not the day an offline till sent it. An end like
     * 23:59:59.999999 counts as the midnight after it.
     */
    public function scopeSoldBetween(Builder $builder, CarbonInterface $start, CarbonInterface $end): Builder
    {
        $date = $builder->qualifyColumn('date');

        return $builder
            ->where($date, '>=', $start->copy()->utc())
            ->where($date, '<', $end->copy()->addMicrosecond()->utc());
    }

    public function scopeIsNotPaid(Builder $builder): Builder
    {
        return $builder->where('is_paid', false);
    }

    public function grandTotalPrice(): Attribute
    {
        return Attribute::make(get: fn () => round($this->total_price - $this->total_discount_per_item - $this->discount_price, 2));
    }

    /**
     * What the shop actually keeps: the gross total minus the platform fee.
     * Reporting only — the customer still pays grand_total_price.
     */
    public function netTotalPrice(): Attribute
    {
        return Attribute::make(get: fn () => $this->grand_total_price - (float) ($this->fee ?? 0));
    }

    /** @return BelongsTo<Table, $this> */
    public function table(): BelongsTo
    {
        return $this->belongsTo(Table::class);
    }

    /** @return HasOne<Receivable, $this> */
    public function receivable(): HasOne
    {
        return $this->hasOne(Receivable::class);
    }

    /**
     * paid, partly_paid or unpaid. A credit sale is recorded as is_paid like any other sale: its debt tells.
     */
    public function paymentStatus(): string
    {
        return $this->receivable?->paymentStatus() ?? ($this->is_paid ? 'paid' : 'unpaid');
    }

    /**
     * @param  Builder<self>  $builder
     * @return Builder<self>
     */
    public function scopeWithPaymentStatus(Builder $builder, string $status): Builder
    {
        return $builder->where(fn (Builder $query) => $query
            ->whereHas('receivable', fn (Builder $receivable) => $receivable->withPaymentStatus($status))
            ->when($status !== 'partly_paid', fn (Builder $query) => $query->orWhere(fn (Builder $query) => $query
                ->whereDoesntHave('receivable')
                ->where('is_paid', $status === 'paid'))));
    }
}
