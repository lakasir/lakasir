<?php

use App\Enums\SalesChannel;
use App\Features\SellingTax;
use App\Features\Voucher as VoucherFeature;
use App\Models\Tenants\PaymentMethod;
use App\Models\Tenants\PriceUnit;
use App\Models\Tenants\Setting;
use App\Models\Tenants\Voucher;
use App\Services\MobileApp\Offline\OfflineSnapshot;
use App\Services\Tenants\ChannelFeeSettings;
use App\Services\Tenants\SellingService;
use Laravel\Pennant\Feature;
use Symfony\Component\Process\Process;
use Tests\RefreshDatabaseWithTenant;

require_once __DIR__.'/helpers.php';

uses(RefreshDatabaseWithTenant::class);

/**
 * resources/js/mobile/offline/calc.js over the snapshot the browser gets, next to SellingService::calculate()
 * over the same input: every total the cashier shows must be the server's.
 */
function offlineLaneBrowserTotals(array $cases, array $snapshot): array
{
    $process = new Process([
        'node',
        __DIR__.'/calc-parity.mjs',
    ], base_path());
    $process->setInput(json_encode([
        'cases' => $cases,
        'products' => $snapshot['products'],
        'settings' => $snapshot['settings'],
        'channels' => $snapshot['channels'],
    ]));
    $process->mustRun();

    return json_decode($process->getOutput(), true, 512, JSON_THROW_ON_ERROR);
}

function offlineLaneVoucherExtra(string $code): array
{
    $voucher = Voucher::whereCode($code)->firstOrFail();

    return [
        'code' => $voucher->code,
        'type' => $voucher->type,
        'nominal' => (float) $voucher->nominal,
        'minimal_buying' => (float) $voucher->minimal_buying,
    ];
}

test('the browser totals match SellingService for every case the cashier can build', function (float $tax) {
    offlineLaneActingAs();
    Feature::activate(VoucherFeature::class);
    if ($tax > 0) {
        Feature::activate(SellingTax::class);
        Setting::set('default_tax', $tax);
    }
    Setting::set(ChannelFeeSettings::percentKey(SalesChannel::GoFood), 20);
    Setting::set(ChannelFeeSettings::fixedKey(SalesChannel::GoFood), 1000);
    Setting::set(ChannelFeeSettings::PPN_KEY, 11);

    $kopi = offlineLaneProduct([
        'selling_price' => 3333,
        'initial_price' => 1000,
        'stock' => 100,
    ]);
    $teh = offlineLaneProduct([
        'selling_price' => 12345.5,
        'initial_price' => 5000,
        'stock' => 100,
    ]);
    $box = PriceUnit::create([
        'product_id' => $teh->id,
        'unit' => 'Box',
        'selling_price' => 99999.99,
        'stock' => 6,
    ]);
    $credit = offlineLaneMethod([
        'name' => 'Credit',
        'is_credit' => true,
    ]);
    $cash = offlineLaneMethod([
        'name' => 'Cash',
        'is_cash' => true,
    ]);
    Voucher::create([
        'name' => 'Persen',
        'code' => 'PERSEN',
        'type' => 'percentage',
        'nominal' => 12.5,
        'kuota' => 5,
        'start_date' => today()->subDay(),
        'expired' => today()->addDay(),
        'minimal_buying' => 1000,
    ]);
    Voucher::create([
        'name' => 'Flat',
        'code' => 'FLAT',
        'type' => 'flat',
        'nominal' => 9999999,
        'kuota' => 5,
        'start_date' => today()->subDay(),
        'expired' => today()->addDay(),
        'minimal_buying' => 0,
    ]);
    Voucher::create([
        'name' => 'Mahal',
        'code' => 'MAHAL',
        'type' => 'flat',
        'nominal' => 1000,
        'kuota' => 5,
        'start_date' => today()->subDay(),
        'expired' => today()->addDay(),
        'minimal_buying' => 99999999,
    ]);

    $base = fn (array $order = []) => array_merge([
        'products' => [
            ['product_id' => $kopi->id, 'qty' => 3, 'discount_price' => 7],
            ['product_id' => $teh->id, 'qty' => 1.5, 'discount_price' => 0, 'note' => 'less sugar'],
            ['product_id' => $teh->id, 'qty' => 2, 'discount_price' => 1234.56, 'price_unit_id' => $box->id],
        ],
        'member_id' => null,
        'table_id' => null,
        'discount_price' => 0,
        'voucher' => null,
        'note' => null,
        'friend_price' => false,
        'channel' => 'direct',
        'payment_method_id' => $cash->id,
        'payed_money' => 500000,
    ], $order);

    $cases = [
        ['input' => $base(), 'extra' => []],
        ['input' => $base(['discount_price' => 1500.25]), 'extra' => []],
        ['input' => $base(['voucher' => 'PERSEN']), 'extra' => ['voucher' => offlineLaneVoucherExtra('PERSEN')]],
        ['input' => $base(['voucher' => 'FLAT']), 'extra' => ['voucher' => offlineLaneVoucherExtra('FLAT')]],
        ['input' => $base(['voucher' => 'MAHAL']), 'extra' => ['voucher' => offlineLaneVoucherExtra('MAHAL')]],
        ['input' => $base(['friend_price' => true, 'total_price' => 150000]), 'extra' => []],
        ['input' => $base(['channel' => 'gofood']), 'extra' => ['fee' => ['percent' => 20.0, 'fixed' => 1000.0, 'ppn' => 11.0]]],
        ['input' => $base(['payment_method_id' => $credit->id, 'payed_money' => 0]), 'extra' => ['credit' => true]],
        ['input' => $base(['discount_price' => 99999999]), 'extra' => []],
    ];

    $browser = offlineLaneBrowserTotals($cases, app(OfflineSnapshot::class)->payload());
    $service = app(SellingService::class);

    foreach ($cases as $i => $case) {
        $server = $service->calculate($case['input']);
        $mine = $browser[$i];

        foreach ([
            'subtotal',
            'total_discount_per_item',
            'discount_price',
            'voucher_base_price',
            'tax',
            'tax_price',
            'total_price',
            'normal_amount_due',
            'amount_due',
            'payed_money',
            'money_changes',
            'fee',
            'fee_percent',
        ] as $key) {
            expect((float) $mine[$key])->toEqualWithDelta((float) $server[$key], 0.000001, "case {$i}: {$key}");
        }
        expect($mine['voucher_applied'])->toBe($server['voucher_applied'], "case {$i}: voucher_applied")
            ->and($mine['friend_price'])->toBe($server['friend_price'], "case {$i}: friend_price")
            ->and(array_map('floatval', array_column($mine['products'], 'price')))->toBe(array_map('floatval', array_column($server['products'], 'price')), "case {$i}: line prices");
    }

    expect($browser[4]['issues'])->toHaveKey('voucher')
        ->and($browser[8]['issues'])->toHaveKey('discount_price')
        ->and($browser[0]['issues'])->toBe([]);
})->with([
    'without tax' => 0.0,
    'with tax' => 11.0,
    'with an odd tax' => 12.5,
]);

test('the browser prices every delivery channel fee from the snapshot like SellingService', function (float $tax) {
    offlineLaneActingAs();
    Feature::activate(VoucherFeature::class);
    if ($tax > 0) {
        Feature::activate(SellingTax::class);
        Setting::set('default_tax', $tax);
    }
    $rates = [
        'gofood' => [20, 1000],
        'shopeefood' => [17.5, 0],
        'grabfood' => [33.33, 1234.5],
        'tiktokshop' => [0, 0],
    ];
    foreach ($rates as $channel => [
        $percent,
        $fixed,
    ]) {
        Setting::set(ChannelFeeSettings::percentKey(SalesChannel::from($channel)), $percent);
        Setting::set(ChannelFeeSettings::fixedKey(SalesChannel::from($channel)), $fixed);
    }
    Setting::set(ChannelFeeSettings::PPN_KEY, 11);

    $kopi = offlineLaneProduct([
        'selling_price' => 3333,
        'initial_price' => 1000,
        'stock' => 100,
    ]);
    $teh = offlineLaneProduct([
        'selling_price' => 12345.5,
        'initial_price' => 5000,
        'stock' => 100,
    ]);
    Voucher::create([
        'name' => 'Persen',
        'code' => 'PERSEN',
        'type' => 'percentage',
        'nominal' => 12.5,
        'kuota' => 5,
        'start_date' => today()->subDay(),
        'expired' => today()->addDay(),
        'minimal_buying' => 1000,
    ]);

    $base = fn (string $channel, array $order = []) => array_merge([
        'products' => [
            ['product_id' => $kopi->id, 'qty' => 3, 'discount_price' => 7],
            ['product_id' => $teh->id, 'qty' => 1.5, 'discount_price' => 0],
        ],
        'member_id' => null,
        'table_id' => null,
        'discount_price' => 0,
        'voucher' => null,
        'note' => null,
        'friend_price' => false,
        'channel' => $channel,
        'payment_method_id' => $channel === 'direct' ? null : PaymentMethod::forChannel(SalesChannel::from($channel))->id,
        'payed_money' => 0,
    ], $order);

    $cases = [['input' => $base('direct'), 'extra' => ['snapshotFee' => true]]];
    foreach (array_keys($rates) as $channel) {
        $cases[] = [
            'input' => $base($channel),
            'extra' => ['snapshotFee' => true],
        ];
        $cases[] = [
            'input' => $base($channel, ['discount_price' => 1500.25]),
            'extra' => ['snapshotFee' => true],
        ];
        $cases[] = [
            'input' => $base($channel, ['voucher' => 'PERSEN']),
            'extra' => ['snapshotFee' => true, 'voucher' => offlineLaneVoucherExtra('PERSEN')],
        ];
        $cases[] = [
            'input' => $base($channel, [
                'friend_price' => true,
                'total_price' => 9000,
            ]),
            'extra' => ['snapshotFee' => true],
        ];
    }

    $browser = offlineLaneBrowserTotals($cases, app(OfflineSnapshot::class)->payload());
    $service = app(SellingService::class);

    foreach ($cases as $i => $case) {
        $server = $service->calculate($case['input']);
        foreach ([
            'amount_due',
            'normal_amount_due',
            'fee',
            'fee_percent',
        ] as $key) {
            expect((float) $browser[$i][$key])->toEqualWithDelta((float) $server[$key], 0.000001, "case {$i} ({$case['input']['channel']}): {$key}");
        }
        expect($browser[$i]['channel'])->toBe($server['channel']);
    }

    expect((float) $browser[1]['fee'])->toBeGreaterThan(0.0);
})->with([
    'without tax' => 0.0,
    'with tax' => 11.0,
]);
