<?php

namespace App\Models\Tenants;

use App\Enums\CashMovementType;
use App\Traits\BelongsToCompany;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Cash moved in or out of the till during a shift. Never edited or deleted:
 * a wrong movement is corrected by recording the opposite one.
 *
 * @property CashMovementType $type
 * @property float $amount
 */
class CashMovement extends Model
{
    use BelongsToCompany;

    protected $guarded = ['id'];

    protected $casts = [
        'type' => CashMovementType::class,
        'amount' => 'float',
    ];

    public function cashDrawer(): BelongsTo
    {
        return $this->belongsTo(CashDrawer::class);
    }

    public function createdBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }
}
