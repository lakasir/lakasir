<?php

namespace App\Models\Tenants;

use App\Enums\SalesChannel;
use App\Traits\BelongsToCompany;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;

/**
 * @mixin IdeHelperPaymentMethod
 *
 * @property-read string $type qr | cash | other (appended accessor)
 * @property-read ?string $qris_image_url
 * @property ?SalesChannel $channel the delivery channel this method settles, null for every sale
 */
class PaymentMethod extends Model
{
    use BelongsToCompany, HasFactory, SoftDeletes;

    protected $guarded = ['id'];

    protected $casts = [
        'is_cash' => 'boolean',
        'is_debit' => 'boolean',
        'is_credit' => 'boolean',
        'is_wallet' => 'boolean',
        'is_qris' => 'boolean',
        'channel' => SalesChannel::class,
    ];

    protected $appends = ['type', 'qris_image_url'];

    public const TYPE_CASH = 'cash';

    public const TYPE_QR = 'qr';

    public const TYPE_OTHER = 'other';

    /**
     * The methods a sale on $channel may use: every method without a channel,
     * plus the channel's own. A delivery sale never offers cash, because that
     * money never reaches the till.
     */
    public function scopeAvailableToChannel(Builder $query, ?SalesChannel $channel): Builder
    {
        $delivery = $channel?->isDelivery() ?? false;

        return $query
            ->where(function (Builder $query) use ($channel, $delivery): void {
                $query->whereNull('channel');
                if ($delivery) {
                    $query->orWhere('channel', $channel->value);
                }
            })
            ->when($delivery, fn (Builder $query): Builder => $query->where('is_cash', false));
    }

    /**
     * Whether a sale on $channel may use this method: the same rule the POS
     * builds its list from, so the checkout cannot record a method the till
     * never offered.
     */
    public function isAvailableToChannel(?SalesChannel $channel): bool
    {
        if ($this->channel !== null && $this->channel !== $channel) {
            return false;
        }

        return ! ($channel?->isDelivery() ?? false) || ! $this->is_cash;
    }

    /**
     * The channel's own method, created on first use. Idempotent: the unique
     * pair of name and channel keeps a second save from adding a duplicate.
     */
    public static function forChannel(SalesChannel $channel): self
    {
        return static::query()->firstOrCreate(
            ['channel' => $channel->value],
            [
                'name' => $channel->label(),
                'is_cash' => false,
                'is_debit' => false,
                'is_credit' => false,
                'is_wallet' => false,
                'is_qris' => false,
            ],
        );
    }

    public function paidSellings(): HasMany
    {
        return $this->hasMany(Selling::class)->isPaid();
    }

    public function paidPurchasings(): HasMany
    {
        return $this->hasMany(Purchasing::class)->where('payment_status', true);
    }

    public function receivablePayments(): HasMany
    {
        return $this->hasMany(ReceivablePayment::class);
    }

    public function transactionUsageCount(): int
    {
        $sellings = $this->paid_sellings_count ?? $this->paidSellings()->count();
        $purchasings = $this->paid_purchasings_count ?? $this->paidPurchasings()->count();
        $receivables = $this->receivable_payments_count ?? $this->receivablePayments()->count();

        return $sellings + $purchasings + $receivables;
    }

    public function isInUse(): bool
    {
        return $this->transactionUsageCount() > 0;
    }

    /**
     * A store needs at least one method, otherwise no sale can ever be made,
     * and a method a transaction or a receivable payment already references
     * cannot be removed.
     */
    public function canBeDeleted(?bool $hasOtherMethods = null): bool
    {
        return ! $this->isInUse() && ($hasOtherMethods ?? static::count() > 1);
    }

    public static function booted(): void
    {
        static::deleting(fn (self $method) => $method->canBeDeleted());

        static::updating(function (self $method): void {
            $before = (new self)->setRawAttributes($method->getRawOriginal());

            if (($before->type === self::TYPE_CASH) !== ($method->type === self::TYPE_CASH) && $method->isInUse()) {
                throw ValidationException::withMessages([
                    'is_cash' => __('This payment method is already used, so it cannot change between cash and non-cash. Create a new one instead.'),
                ]);
            }
        });
    }

    public function icon(): Attribute
    {
        return Attribute::make(
            get: fn ($value) => config('app.url').'/'.$value,
        );
    }

    /**
     * How a POS client should take this payment: cash (amount + change),
     * qr (show the merchant QRIS image) or other (simple confirmation).
     */
    public function type(): Attribute
    {
        return Attribute::make(
            get: function (): string {
                if ($this->is_qris) {
                    return self::TYPE_QR;
                }

                if ($this->is_cash && ! $this->is_credit && ! $this->is_debit && ! $this->is_wallet) {
                    return self::TYPE_CASH;
                }

                return self::TYPE_OTHER;
            },
        );
    }

    public function qrisImageUrl(): Attribute
    {
        return Attribute::make(
            get: fn (): ?string => $this->qris_image
                ? Storage::disk(config('filesystems.upload_disk'))->url($this->qris_image)
                : null,
        );
    }
}
