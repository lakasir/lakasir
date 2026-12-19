<?php

use App\Models\Company;
use App\Models\Tenants\About;
use App\Models\Tenants\Category;
use App\Models\Tenants\Product;
use App\Services\Tenants\ReportPdf;
use App\Services\Tenants\SellingReportService;
use Illuminate\Support\Facades\DB;
use Tests\RefreshDatabaseWithTenant;

uses(RefreshDatabaseWithTenant::class);

beforeEach(function () {
    About::create(['shop_name' => 'Toko Budi', 'business_type' => 'retail']);
    $product = Product::factory()->create([
        'category_id' => Category::factory()->create()->id,
        'name' => 'Kopi Susu',
        'sku' => 'KOP-001',
        'initial_price' => 5000,
        'selling_price' => 10000,
        'stock' => 100,
    ]);

    $id = DB::table('sellings')->insertGetId([
        'company_id' => Company::currentId(),
        'date' => now()->toDateString(),
        'code' => 'SELL0001',
        'payed_money' => 50000,
        'money_changes' => 0,
        'total_price' => 50000,
        'total_qty' => 1,
        'total_cost' => 30000,
        'total_discount_per_item' => 0,
        'discount_price' => 0,
        'channel' => 'grabfood',
        'fee' => 10000,
        'is_paid' => true,
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    DB::table('selling_details')->insert([
        'company_id' => Company::currentId(),
        'selling_id' => $id,
        'product_id' => $product->id,
        'qty' => 1,
        'price' => 50000,
        'cost' => 30000,
        'discount_price' => 0,
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    $this->data = (new SellingReportService)->generate([
        'start_date' => now()->toDateString(),
        'end_date' => now()->toDateString(),
    ]);
});

test('the selling report PDF carries the channel column and the per-channel summary', function () {
    $html = app(ReportPdf::class)->pdf('reports.selling', $this->data)->getDomPDF()->outputHtml();

    expect($html)
        ->toContain('Channel')
        ->toContain('GrabFood')
        ->toContain('Platform fee')
        ->toContain('Net received')
        ->toContain('40,000');
});

test('the rendered report is a PDF', function () {
    expect(app(ReportPdf::class)->render('reports.selling', $this->data)->getContent())
        ->toStartWith('%PDF');
});
