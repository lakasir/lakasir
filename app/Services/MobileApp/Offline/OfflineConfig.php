<?php

namespace App\Services\MobileApp\Offline;

use App\Enums\SalesChannel;

/**
 * window.lakasirOffline for resources/js/mobile/offline: the endpoints, the session
 * scope (null when the user may not sell, then only the app shell is cached), a fresh
 * CSRF token and the strings the local-first cashier builds in the browser.
 */
class OfflineConfig
{
    private const STRINGS = [
        ':count unsent',
        'Sending…',
        'Offline',
        'A sale was stored with a different total. Check the pending sales.',
        ':count transactions sent',
        ':count sent today',
        'Add discount',
        'Add note',
        'Add voucher',
        'Base unit',
        'Cart',
        'Cash in',
        'Cash movement recorded',
        'Cash movement saved on this device',
        'Cash out',
        'Cash received :received is :short short of the new total',
        'Cashier',
        'Change',
        'Choose a due date',
        'Choose a member first',
        'Choose a payment method',
        'Code',
        ':count Selected',
        ':count stock',
        ':count item',
        ':count items',
        'Date',
        'Discard this cash movement? It was not stored on the server.',
        'Discard this sale? It was not stored on the server.',
        'Discount',
        'Discount per items',
        'Enter an amount and a reason.',
        'incl. :amount not sent yet',
        'Includes :count not sent yet from this device',
        'Fix the cart first.',
        'Member',
        ':name added',
        'Needs a connection',
        'No member',
        'No product with code :code',
        'No shift is open. Opening a shift needs a connection.',
        'No table',
        'Not applied',
        'Not enough',
        'Not enough cash',
        'Not set',
        'Offline sale, not sent yet',
        'Out of stock',
        'Payment',
        'Payment successful!',
        'Platform fee',
        'Price unit not found',
        'Product not found',
        'Quantity must be at least 1',
        'Recorded in the current shift',
        'Sent to the printer',
        'Set',
        'Sign in again to send the unsent sales.',
        'Stock is out',
        'Subtotal',
        'Table',
        'Tax',
        'Tax (:rate%)',
        'Thank you!',
        'The cart is empty',
        'The cash movement was not accepted',
        'The sale was not accepted',
        'The shift was closed. Open a shift to continue selling.',
        'The total changed',
        'The voucher no longer applies.',
        'This item is no longer in the cart.',
        'This needs a connection.',
        'This payment method needs a connection.',
        'Total',
        'Total change',
        'Total changed from :offline to :server',
        'Total payment',
        'Voucher',
        'The custom total must be more than 0.',
        'A friend price cannot be more than the normal total.',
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
                'cashMovements' => route('app.offline.cash-movements', absolute: false),
                'checkout' => route('app.pos.checkout', absolute: false),
                'cartForget' => route('app.offline.cart.forget', absolute: false),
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

        foreach (SalesChannel::cases() as $channel) {
            $strings['channel.'.$channel->value] = $channel->label();
        }

        return $strings;
    }
}
