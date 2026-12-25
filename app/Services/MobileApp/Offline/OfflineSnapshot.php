<?php

namespace App\Services\MobileApp\Offline;

use App\Enums\SalesChannel;
use App\Features\Discount;
use App\Features\Member as MemberFeature;
use App\Features\PaymentShortcutButton;
use App\Features\PosV2;
use App\Features\ProductBarcode;
use App\Features\ProductStock;
use App\Features\SellingTax;
use App\Features\Voucher as VoucherFeature;
use App\Livewire\App\Support\Access;
use App\Models\Company;
use App\Models\Tenants\About;
use App\Models\Tenants\Barcode;
use App\Models\Tenants\CartItem;
use App\Models\Tenants\CashDrawer;
use App\Models\Tenants\Category;
use App\Models\Tenants\Member;
use App\Models\Tenants\PaymentMethod;
use App\Models\Tenants\PriceUnit;
use App\Models\Tenants\Product;
use App\Models\Tenants\Selling;
use App\Models\Tenants\Setting;
use App\Models\Tenants\Stock;
use App\Models\Tenants\Table;
use App\Models\Tenants\Voucher;
use App\Services\MobileApp\Pos\PosCart;
use App\Services\MobileApp\Pos\PosCheckout;
use App\Services\Tenants\CashDrawerService;
use App\Services\Tenants\ChannelFeeSettings;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Database\Eloquent\Model;
use Laravel\Pennant\Feature;

/**
 * What the local-first cashier (resources/js/mobile/offline) keeps in IndexedDB to sell
 * online and offline from the same screens: the sellable catalog with price units, barcodes and stock, categories,
 * payment methods, the sales channels with their methods and platform fee, members, vouchers, tables, the settings
 * that change a total, and the open shift. version() is a cheap cursor over the same tables, so a till that is up to
 * date downloads nothing.
 */
class OfflineSnapshot
{
    public const PERMISSION = 'create selling';

    public static function allowed(): bool
    {
        return Access::allows(self::PERMISSION, PosV2::class);
    }

    /**
     * The IndexedDB name of a session: one user in one shop, so a shared device never
     * shows or sends another cashier's pending sales.
     */
    public static function scope(?Authenticatable $user = null): string
    {
        $user ??= auth()->user();

        return $user
            ? substr(hash_hmac('sha256', $user->getAuthIdentifier().'|'.Company::currentId(), (string) config('app.key')), 0, 24)
            : 'guest';
    }

    public function version(): string
    {
        $tables = [];

        foreach ([
            Product::class,
            PriceUnit::class,
            Barcode::class,
            Category::class,
            Stock::class,
            PaymentMethod::class,
            Member::class,
            Voucher::class,
            Table::class,
        ] as $model) {
            /** @var Model $instance */
            $instance = new $model;
            $row = $model::query()->toBase()->selectRaw('count(*) as total, max('.$instance->getTable().'.updated_at) as changed')->first();
            $tables[$instance->getTable()] = [
                (int) ($row->total ?? 0),
                (string) ($row->changed ?? ''),
            ];
        }

        return sha1(json_encode([
            'tables' => $tables,
            'settings' => $this->settings(),
            'fees' => $this->fees(),
            'shift' => $this->shift(),
            'user' => auth()->id(),
            'company' => Company::currentId(),
            'members' => PosCart::membersEnabled(),
            'vouchers' => Access::allows(null, VoucherFeature::class),
        ]));
    }

    /**
     * @return array<string, mixed>
     */
    public function payload(): array
    {
        return [
            'version' => $this->version(),
            'generated_at' => now()->toIso8601String(),
            'scope' => self::scope(),
            'cashier' => ['id' => auth()->id(), 'name' => (string) (auth()->user()?->name ?: auth()->user()?->email)],
            'shop' => $this->shop(),
            'settings' => $this->settings(),
            'shift' => $this->shift(),
            'categories' => Category::query()->orderBy('name')->get([
                'id',
                'name',
            ])
                ->map(fn (Category $category): array => [
                    'id' => $category->id,
                    'name' => (string) $category->name,
                ])->all(),
            'products' => $this->products(),
            'payment_methods' => $this->methods(SalesChannel::Direct),
            'channels' => $this->channels(),
            'members' => $this->members(),
            'vouchers' => $this->vouchers(),
            'tables' => Table::query()->orderBy('number')->get([
                'id',
                'number',
            ])
                ->map(fn (Table $table): array => [
                    'id' => $table->id,
                    'number' => (string) $table->number,
                ])->all(),
        ];
    }

    /**
     * The signed-in cashier's server cart and order, so a connection lost mid-sale leaves
     * the same cart on the offline till. Voucher and friend price are online-only and are
     * reported so the till can say they were dropped.
     *
     * @return array{lines: list<array<string, mixed>>, order: array<string, mixed>}
     */
    public function cart(): array
    {
        $order = app(PosCart::class)->order();

        return [
            'lines' => CartItem::query()
                ->where('user_id', auth()->id())
                ->orderBy('created_at')
                ->orderBy('id')
                ->get([
                    'id',
                    'product_id',
                    'qty',
                    'price_unit_id',
                    'discount_price',
                    'note',
                ])
                ->map(fn (CartItem $line): array => [
                    'id' => $line->id,
                    'product_id' => $line->product_id,
                    'qty' => (float) $line->qty,
                    'price_unit_id' => $line->price_unit_id,
                    'discount_price' => (float) ($line->discount_price ?? 0),
                    'note' => $line->note,
                ])
                ->all(),
            'order' => [
                'member_id' => $order['member_id'] ?: null,
                'table_id' => $order['table_id'] ?: null,
                'discount_price' => (float) ($order['discount_price'] ?: 0),
                'note' => $order['note'],
                'voucher' => $order['voucher'] ?: null,
                'friend_price' => (bool) $order['friend_price'],
                'channel' => (string) ($order['channel'] ?: SalesChannel::Direct->value),
            ],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function settings(): array
    {
        return [
            'currency' => (string) Setting::get('currency', 'IDR'),
            'tax_rate' => Feature::active(SellingTax::class) ? (float) Setting::get('default_tax', 0) : 0.0,
            'cash_drawer_enabled' => (bool) Setting::get('cash_drawer_enabled', false),
            'selling_method' => (string) Setting::get('selling_method', config('setting.selling_method')),
            'features' => [
                'discount' => Feature::active(Discount::class),
                'members' => PosCart::membersEnabled(),
                'vouchers' => Access::allows(null, VoucherFeature::class),
                'show_stock' => (bool) feature(ProductStock::class),
                'barcode' => (bool) feature(ProductBarcode::class),
                'quick_amounts' => (bool) feature(PaymentShortcutButton::class),
                'member_feature' => (bool) feature(MemberFeature::class),
            ],
        ];
    }

    /**
     * The open shift. With movement cash drawer it carries the shift's cash movements (the cash in /
     * out screen renders them offline); with close cash drawer also the till numbers of
     * CashDrawerService::summary() and the client references of the shift's sales, so the till
     * adds only the sales and movements of this device the server does not have yet.
     *
     * @return array{enabled: bool, open: bool, id: ?int, opened_at: ?string, movements?: list<array<string, mixed>>, till?: array<string, mixed>}
     */
    public function shift(): array
    {
        $enabled = (bool) Setting::get('cash_drawer_enabled', false);
        $drawer = $enabled ? CashDrawer::lastOpened()->first() : null;

        $shift = [
            'enabled' => $enabled,
            'open' => ! $enabled || $drawer !== null,
            'id' => $drawer?->id,
            'opened_at' => $drawer?->created_at?->toIso8601String(),
        ];

        if ($drawer === null || ! Access::allows('movement cash drawer')) {
            return $shift;
        }

        $summary = app(CashDrawerService::class)->summary($drawer);
        $shift['movements'] = array_map(fn (array $movement): array => [
            'id' => $movement['id'],
            'type' => $movement['type'],
            'amount' => (float) $movement['amount'],
            'reason' => (string) $movement['reason'],
            'client_reference' => $movement['client_reference'] ?? null,
            'created_at' => $movement['created_at']?->toIso8601String(),
        ], $summary['movements']);

        if (Access::allows('close cash drawer')) {
            $shift['till'] = [
                'opening_cash' => (float) $summary['opening_cash'],
                'cash_sales' => (float) $summary['cash_sales'],
                'cash_in' => (float) $summary['cash_in'],
                'cash_out' => (float) $summary['cash_out'],
                'expected_cash' => (float) $summary['expected_cash'],
                'sales' => Selling::query()->where('cash_drawer_id', $drawer->id)->whereNotNull('client_reference')
                    ->pluck('client_reference')->map(fn ($reference): string => (string) $reference)->all(),
            ];
        }

        return $shift;
    }

    /**
     * @return array{name: string, location: ?string}
     */
    private function shop(): array
    {
        $about = About::first();

        return [
            'name' => (string) ($about?->shop_name ?: config('app.name')),
            'location' => $about?->shop_location ?: null,
        ];
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function products(): array
    {
        $barcodes = Barcode::query()
            ->where('is_active', true)
            ->get([
                'product_id',
                'code',
            ])
            ->groupBy('product_id');

        return Product::query()
            ->where('show', true)
            ->withAvailableStock()
            ->with(['priceUnits'])
            ->orderBy('name')
            ->orderBy('id')
            ->get()
            ->map(fn (Product $product): array => [
                'id' => $product->id,
                'name' => (string) $product->name,
                'sku' => $product->sku !== null ? (string) $product->sku : null,
                'unit' => (string) ($product->unit ?: 'pcs'),
                'category_id' => $product->category_id,
                'selling_price' => (float) $product->selling_price,
                'tracks_stock' => $product->tracksStock(),
                'available_stock' => (float) ($product->available_stock ?? 0),
                'image' => $product->hero_image !== Product::PLACEHOLDER_IMAGE ? $product->hero_image : null,
                'barcodes' => ($barcodes->get($product->id)?->pluck('code')->map(fn ($code): string => (string) $code)->values()->all()) ?? [],
                'price_units' => $product->priceUnits
                    ->map(fn (PriceUnit $unit): array => [
                        'id' => $unit->id,
                        'unit' => (string) $unit->unit,
                        'selling_price' => (float) $unit->selling_price,
                        'stock' => (float) $unit->stock,
                    ])
                    ->values()
                    ->all(),
            ])
            ->values()
            ->all();
    }

    /**
     * The methods a sale on $channel may use. Every method but credit works offline: QRIS is the
     * shop's static image (cached by the service worker), confirmed by the cashier.
     *
     * @return list<array{id: int, name: string, type: string, is_credit: bool, qris_image_url: ?string, channel: ?string, offline: bool}>
     */
    private function methods(SalesChannel $channel): array
    {
        return array_values(array_map(
            fn (array $method): array => $method + ['offline' => ! $method['is_credit']],
            app(PosCheckout::class)->methodsFor($channel),
        ));
    }

    /**
     * Every sales channel with its methods and platform fee, so the till picks a delivery channel
     * and prices its fee (calc.js channelFee, the rule of ChannelFeeSettings::feeFor()) offline.
     *
     * @return list<array{value: string, delivery: bool, methods: list<array<string, mixed>>, fee: array{percent: float, fixed: float, ppn: float}}>
     */
    private function channels(): array
    {
        $fees = $this->fees();

        return array_map(fn (SalesChannel $case): array => [
            'value' => $case->value,
            'delivery' => $case->isDelivery(),
            'methods' => $this->methods($case),
            'fee' => $fees[$case->value],
        ], SalesChannel::cases());
    }

    /**
     * @return array<string, array{percent: float, fixed: float, ppn: float}>
     */
    private function fees(): array
    {
        $settings = app(ChannelFeeSettings::class);
        $fees = [];

        foreach (SalesChannel::cases() as $case) {
            $fees[$case->value] = $case->isDelivery()
                ? [
                    'percent' => $settings->percent($case),
                    'fixed' => $settings->fixed($case),
                    'ppn' => $settings->ppn(),
                ]
                : [
                    'percent' => 0.0,
                    'fixed' => 0.0,
                    'ppn' => 0.0,
                ];
        }

        return $fees;
    }

    /**
     * @return list<array{id: int, name: string, code: ?string, email: ?string}>
     */
    private function members(): array
    {
        if (! PosCart::membersEnabled()) {
            return [];
        }

        return Member::query()
            ->orderBy('name')
            ->get([
                'id',
                'name',
                'code',
                'email',
            ])
            ->map(fn (Member $member): array => [
                'id' => $member->id,
                'name' => (string) $member->name,
                'code' => $member->code !== null ? (string) $member->code : null,
                'email' => $member->email !== null ? (string) $member->email : null,
            ])
            ->all();
    }

    /**
     * The vouchers the cart can offer; applying one is checked on the server (ServesLocalCart), so
     * it is online-only. type / nominal let the browser price the cart like SellingService.
     *
     * @return list<array<string, mixed>>
     */
    private function vouchers(): array
    {
        if (! Access::allows(null, VoucherFeature::class)) {
            return [];
        }

        return Voucher::query()
            ->where('start_date', '<=', today()->format('Y-m-d'))
            ->where('expired', '>=', today()->format('Y-m-d'))
            ->where('kuota', '>', 0)
            ->orderBy('code')
            ->get([
                'id',
                'code',
                'name',
                'type',
                'nominal',
                'minimal_buying',
                'expired',
            ])
            ->map(fn (Voucher $voucher): array => [
                'id' => $voucher->id,
                'code' => (string) $voucher->code,
                'name' => $voucher->name !== null ? (string) $voucher->name : null,
                'type' => (string) $voucher->type,
                'nominal' => (float) $voucher->nominal,
                'minimal_buying' => (float) $voucher->minimal_buying,
                'expired' => (string) $voucher->expired,
            ])
            ->all();
    }
}
