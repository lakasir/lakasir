<?php

namespace App\Models\Tenants;

use App\Traits\BelongsToCompany;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * @mixin IdeHelperCashDrawer
 */
class CashDrawer extends Model
{
    use BelongsToCompany, HasFactory;

    protected $guarded = ['id'];

    protected $casts = [
        'closed_at' => 'datetime',
        'reminder_snoozed_until' => 'datetime',
    ];

    /** Hours a shift may stay open before the POS reminds the cashier to close it, 0 when off. */
    public static function reminderHours(): int
    {
        $hours = Setting::get('shift_reminder_hours');

        return is_numeric($hours) ? max(0, (int) $hours) : 8;
    }

    public function openedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'opened_by');
    }

    public function closedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'closed_by');
    }

    public function sellings(): HasMany
    {
        return $this->hasMany(Selling::class);
    }

    public function movements(): HasMany
    {
        return $this->hasMany(CashMovement::class);
    }

    public function scopeToday()
    {
        return $this->whereDate('created_at', now());
    }

    public function scopeLastOpened()
    {
        return $this->whereNull('closed_by')->latest();
    }
}
