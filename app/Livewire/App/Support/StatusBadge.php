<?php

namespace App\Livewire\App\Support;

/**
 * One colour, icon and label per record status, used by <x-ui.status-badge> on every /app screen
 * (purchasing, stock opname, receivable, selling, voucher, product, payment method, cash drawer).
 */
class StatusBadge
{
    /**
     * @var array<string, array{0: string, 1: string, 2: string}>
     */
    private const MAP = [
        'pending' => ['gray', 'heroicon-s-clock', 'Pending'],
        'draft' => ['gray', 'heroicon-s-pencil', 'Draft'],
        'reviewing' => ['warning', 'heroicon-s-eye', 'Reviewing'],
        'approved' => ['success', 'heroicon-s-check-circle', 'Approved'],
        'rejected' => ['danger', 'heroicon-s-x-circle', 'Rejected'],
        'paid' => ['success', 'heroicon-s-check-circle', 'Paid'],
        'paid_off' => ['success', 'heroicon-s-check-circle', 'Paid off'],
        'unpaid' => ['danger', 'heroicon-s-exclamation-circle', 'Unpaid'],
        'active' => ['success', 'heroicon-s-check-circle', 'Active'],
        'inactive' => ['gray', 'heroicon-s-minus-circle', 'Inactive'],
        'expired' => ['danger', 'heroicon-s-x-circle', 'Expired'],
        'deleted' => ['danger', 'heroicon-s-trash', 'Deleted'],
        'open' => ['primary', 'heroicon-s-lock-open', 'Still open'],
        'closed' => ['gray', 'heroicon-s-lock-closed', 'Closed'],
        'non_stock' => ['warning', 'heroicon-s-archive-box-x-mark', 'Non stock'],
    ];

    public static function normalize(string|bool|null $status): string
    {
        return strtolower(str_replace([
            ' ',
            '-',
        ], '_', trim((string) $status)));
    }

    public static function known(string|bool|null $status): bool
    {
        return array_key_exists(self::normalize($status), self::MAP);
    }

    public static function color(string|bool|null $status): string
    {
        return self::MAP[self::normalize($status)][0] ?? 'gray';
    }

    public static function icon(string|bool|null $status): ?string
    {
        return self::MAP[self::normalize($status)][1] ?? null;
    }

    public static function label(string|bool|null $status): string
    {
        $key = self::normalize($status);

        return __(self::MAP[$key][2] ?? ucfirst(str_replace('_', ' ', $key)));
    }

    public static function paid(bool $paid): string
    {
        return $paid ? 'paid' : 'unpaid';
    }
}
