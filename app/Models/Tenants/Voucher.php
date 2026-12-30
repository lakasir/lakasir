<?php

namespace App\Models\Tenants;

use App\Traits\BelongsToCompany;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

/**
 * @mixin IdeHelperVoucher
 */
class Voucher extends Model
{
    use BelongsToCompany, HasFactory;

    protected $guarded = ['id'];

    /**
     * The expiry is a plain date and the voucher still counts on that day.
     */
    public function isExpiredOn(string $date): bool
    {
        return substr((string) $this->expired, 0, 10) < $date;
    }
}
