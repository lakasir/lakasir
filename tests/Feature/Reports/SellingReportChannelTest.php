<?php

use App\Models\Company;
use App\Models\Tenants\About;
use App\Models\Tenants\Category;
use App\Models\Tenants\Product;
use App\Services\Tenants\SellingReportService;
use Illuminate\Support\Facades\DB;
use Tests\RefreshDatabaseWithTenant;

uses(RefreshDatabaseWithTenant::class);

function reportSale(array $attributes, float $price, float $cost): void
{
    $id = DB::table('sellings')->insertGetId(array_merge([
        'company_id' => Company::currentId(),
        'date' => now()->toDateString(),
        'code' => 'SELL'.str_pad((string) (DB::table('sellings')->count() + 1), 4, '0', STR_PAD_LEFT),
        'payed_money' => $price,
        'money_changes' => 0,
        'total_qty' => 1,
        'total_cost' => $cost,
        'is_paid' => true,
        'created_at' => now(),
        'updated_at' => now(),
    ], $attributes));

    DB::table('selling_details')->insert([
        'company_id' => Company::currentId(),
        'selling_id' => $id,
        'product_id' => test()->product->id,
        'qty' => 1,
        'price' => $price,
        'cost' => $cost,
        'discount_price' => 0,
        'created_at' => now(),
        'updated_at' => now(),
    ]);
}

beforeEach(function () {
    About::create(['shop_name' => 'Toko Budi', 'business_type' => 'retail']);
    $this->product = Product::factory()->create([
        'category_id' => Category::factory()->create()->id,
        'name' => 'Kopi Susu',
        'sku' => 'KOP-001',
        'initial_price' => 5000,
        'selling_price' => 10000,
        'stock' => 1000,
    ]);
    $this->range = ['start_date' => now()->toDateString(), 'end_date' => now()->toDateString()];
});

test('the channel summary reports gross, fee and net per channel', function () {
    reportSale(['channel' => 'grabfood', 'fee' => 10000, 'total_price' => 50000, 'discount_price' => 0, 'total_discount_per_item' => 0], 50000, 30000);
    reportSale(['channel' => 'grabfood', 'fee' => 5000, 'total_price' => 20000, 'discount_price' => 0, 'total_discount_per_item' => 0], 20000, 10000);
    reportSale(['total_price' => 30000, 'discount_price' => 0, 'total_discount_per_item' => 0], 30000, 10000);

    $channels = collect((new SellingReportService)->generate($this->range)['channels'])->keyBy('channel');

    expect($channels['grabfood']['count'])->toBe(2)
        ->and($channels['grabfood']['gross'])->toBe('70,000')
        ->and($channels['grabfood']['fee'])->toBe('15,000')
        ->and($channels['grabfood']['net'])->toBe('55,000')
        ->and($channels['direct']['gross'])->toBe('30,000')
        ->and($channels['direct']['fee'])->toBe('0');
});

test('the fee is subtracted once from the profit, not from every total', function () {
    reportSale(['channel' => 'shopeefood', 'fee' => 10000, 'total_price' => 50000, 'discount_price' => 0, 'total_discount_per_item' => 0], 50000, 30000);

    $report = (new SellingReportService)->generate($this->range);

    expect($report['footer']['total_gross'])->toBe('50,000')
        ->and($report['footer']['total_net_profit_after_discount_selling'])->toBe('20,000')
        ->and($report['footer']['total_fee'])->toBe('10,000')
        ->and($report['footer']['total_net_profit_after_fee'])->toBe('10,000');
});

test('a sale with no channel counts as direct with no fee', function () {
    reportSale(['total_price' => 30000, 'discount_price' => 0, 'total_discount_per_item' => 0], 30000, 10000);

    $report = (new SellingReportService)->generate($this->range);

    expect($report['reports'][0]['channel'])->toBe('Direct sale')
        ->and($report['channels'])->toHaveCount(1)
        ->and($report['channels'][0]['channel'])->toBe('direct')
        ->and($report['channels'][0]['fee'])->toBe('0');
});
