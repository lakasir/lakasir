<?php

namespace App\Http\Controllers;

use App\Models\Tenants\CashDrawer;
use App\Models\Tenants\Setting;
use Illuminate\Http\JsonResponse;

/**
 * Polled by the POS page every minute while it is visible, so it answers from
 * one row and never renders the Livewire component (a wire:poll would ship
 * ~100 KB of HTML per tick).
 */
class ShiftReminderController extends Controller
{
    public function __invoke(): JsonResponse
    {
        $hours = CashDrawer::reminderHours();
        $drawer = $hours > 0 && Setting::get('cash_drawer_enabled', false)
            ? CashDrawer::lastOpened()->first(['created_at', 'reminder_snoozed_until'])
            : null;

        if ($drawer === null) {
            return response()->json(['due' => false, 'opened_at' => null, 'hours' => null]);
        }

        $due = now()->gte($drawer->created_at->copy()->addHours($hours))
            && ($drawer->reminder_snoozed_until === null || now()->gte($drawer->reminder_snoozed_until));

        return response()->json([
            'due' => $due,
            'opened_at' => $drawer->created_at->toIso8601String(),
            'hours' => round($drawer->created_at->diffInMinutes(now()) / 60, 1),
        ]);
    }
}
