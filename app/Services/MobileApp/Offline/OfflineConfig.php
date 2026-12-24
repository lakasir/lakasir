<?php

namespace App\Services\MobileApp\Offline;

/**
 * window.lakasirOffline for resources/js/mobile/offline: the endpoints, the session
 * scope (null when the user may not sell, then only the app shell is cached), a fresh
 * CSRF token and the strings the offline till shows.
 */
class OfflineConfig
{
    private const STRINGS = [
        'Offline',
        ':count unsent',
        'Sending…',
        'Product not found',
        'Quantity must be at least 1',
        'Price unit not found',
        'Stock is out',
        'The cart is empty',
        'Not enough cash',
        'Fix the cart first.',
        'This payment method needs a connection.',
        ':count offline sales sent',
        'A sale was stored with a different total. Check the pending sales.',
        'The sale was not accepted',
        ':name added',
        'Sent to the printer',
        'Finish or clear the offline cart first.',
        'Total changed from :offline to :server',
        'Cash received :received is :short short of the new total',
        'Recorded in the current shift',
        'Code',
        'Date',
        'Cashier',
        'Table',
        'Member',
        'Discount',
        'Subtotal',
        'Tax',
        'Total',
        'Change',
        'Thank you!',
        'Offline sale, not sent yet',
    ];

    private const STATUSES = [
        'pending' => 'Waiting to send',
        'syncing' => 'Sending',
        'synced' => 'Sent',
        'held' => 'Waiting for a shift',
        'rejected' => 'Needs attention',
    ];

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        $allowed = auth()->check() && OfflineSnapshot::allowed();

        return [
            'authenticated' => auth()->check(),
            'scope' => $allowed ? OfflineSnapshot::scope() : null,
            'csrf' => csrf_token(),
            'swScope' => '/app/',
            'urls' => [
                'sw' => route('app.offline.sw', absolute: false),
                'snapshot' => route('app.offline.snapshot', absolute: false),
                'sync' => route('app.offline.sync', absolute: false),
                'ping' => route('app.offline.ping', absolute: false),
                'offline' => route('app.offline.page', absolute: false),
                'pos' => route('app.pos', absolute: false),
                'printer' => asset('js/app/printer.js'),
            ],
            't' => $this->strings(),
        ];
    }

    /**
     * @return array<string, string>
     */
    public function strings(): array
    {
        $strings = [];

        foreach (self::STRINGS as $key) {
            $strings[$key] = __($key);
        }

        foreach (self::STATUSES as $status => $label) {
            $strings['status.'.$status] = __($label);
        }

        return $strings;
    }
}
