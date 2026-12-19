<?php

return [
    /*
     * The default selling method, used when a shop has not set one:
     * fifo, lifo or normal. Read through config() so `php artisan config:cache`
     * keeps working.
     */
    'selling_method' => env('SELLING_METHOD', 'fifo'),

    'key' => [
        'currency',
        'selling_method',
        'cash_drawer_enabled',
        'secure_initial_price_enabled',
        'secure_initial_price_using_pin',
        'default_tax',
        'minimum_stock_nofication',
        'channel_fee_ppn',
        'channel_fee_gofood_percent',
        'channel_fee_gofood_fixed',
        'channel_fee_shopeefood_percent',
        'channel_fee_shopeefood_fixed',
        'channel_fee_grabfood_percent',
        'channel_fee_grabfood_fixed',
        'channel_fee_tiktokshop_percent',
        'channel_fee_tiktokshop_fixed',
    ],
];
