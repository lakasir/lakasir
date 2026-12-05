<?php

namespace App\Models\Tenants;

use App\Traits\BelongsToCompany;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Facades\Storage;

/**
 * @mixin IdeHelperPaymentMethod
 *
 * @property-read string $type qr | cash | other (appended accessor)
 * @property-read ?string $qris_image_url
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
    ];

    protected $appends = ['type', 'qris_image_url'];

    public const TYPE_CASH = 'cash';

    public const TYPE_QR = 'qr';

    public const TYPE_OTHER = 'other';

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
