<?php

namespace App\Filament\Tenant\Pages;

use App\Enums\SalesChannel;
use App\Features\PosV2;
use App\Filament\Tenant\Pages\POS\Concerns\BrowsesCatalog;
use App\Filament\Tenant\Pages\POS\Concerns\BrowsesHistory;
use App\Filament\Tenant\Pages\POS\Concerns\EditsOrder;
use App\Filament\Tenant\Pages\POS\Concerns\InteractsWithCart;
use App\Filament\Tenant\Pages\POS\Concerns\ManagesShift;
use App\Filament\Tenant\Pages\POS\Concerns\PrintsEscPos;
use App\Filament\Tenant\Pages\POS\Concerns\TakesPayment;
use App\Models\Tenants\About;
use App\Models\Tenants\CartItem;
use App\Models\Tenants\CashDrawer;
use App\Models\Tenants\Category;
use App\Models\Tenants\Member;
use App\Models\Tenants\Product;
use App\Models\Tenants\Profile;
use App\Models\Tenants\Selling;
use App\Models\Tenants\Setting;
use App\Models\Tenants\Table;
use App\Models\Tenants\Voucher;
use App\Traits\HasTranslatableResource;
use Filament\Pages\Page;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;
use Livewire\Attributes\Locked;

/**
 * POS v2: the cashier screen that matches the mobile POS app.
 *
 * One Livewire page, split by area into traits under POS\Concerns. Each trait
 * owns its state, actions and the partials under views/filament/tenant/pages/pos/<area>/.
 * Server logic (totals, checkout, cash drawer, vouchers) stays in the services;
 * this page only gathers input and shows their answers.
 *
 * Livewire computed properties (#[Computed] methods in the traits):
 *
 * @property-read \Illuminate\Database\Eloquent\Collection<int, CartItem> $cartLines
 * @property-read float $cartCount
 * @property-read array<string, mixed> $totals
 * @property-read Collection<int, Product> $catalogFetched
 * @property-read Collection<int, Product> $catalogProducts
 * @property-read bool $catalogHasMore
 * @property-read Collection<int, Category> $catalogCategories
 * @property-read Collection<int, Member> $memberResults
 * @property-read ?Member $orderMember
 * @property-read \Illuminate\Database\Eloquent\Collection<int, Voucher> $availableVouchers
 * @property-read Collection<int, Table> $orderTables
 * @property-read ?Member $paymentMember
 * @property-read array{items: Collection<int, Model>, hasMore: bool, error: bool} $historyList
 * @property-read ?Selling $historySelected
 * @property-read ?CashDrawer $historyDrawer
 * @property-read SalesChannel $channel
 */
class POS extends Page
{
    use BrowsesCatalog;
    use BrowsesHistory;
    use EditsOrder;
    use HasTranslatableResource;
    use InteractsWithCart;
    use ManagesShift;
    use PrintsEscPos;
    use TakesPayment;

    public static ?string $label = 'POS V2';

    protected static ?string $navigationIcon = 'heroicon-o-bolt';

    protected static string $view = 'filament.tenant.pages.pos.index';

    protected static string $layout = 'filament-panels::components.layout.base';

    public string $currency = 'IDR';

    public string $locale = 'en';

    /** Selling to print (receipt partial in the print area), set by printReceipt(). */
    #[Locked]
    public ?int $printSellingId = null;

    /** Cash drawer to print (shift report partial in the print area), set by printShiftReport(). */
    #[Locked]
    public ?int $printCashDrawerId = null;

    /** The rollout flag gates the page itself, not only its menu item (a URL must not bypass it). */
    public static function canAccess(): bool
    {
        return can('create selling') && feature(PosV2::class);
    }

    public function mount(): void
    {
        $this->currency = (string) Setting::get('currency', 'IDR');
        $this->locale = Profile::get()->locale ?? 'en';

        $this->mountCatalog();
        $this->mountOrder();
        $this->mountPayment();
        $this->mountShift();
        $this->mountHistory();
    }

    public function getTitle(): string
    {
        return __('Cashier');
    }

    public function shopName(): string
    {
        return once(fn (): string => (string) (About::first()?->shop_name ?? config('app.name')));
    }

    /**
     * Show a short message in the POS toast (not a Filament notification, which
     * sits under the order pane on a phone).
     */
    public function toast(string $message, string $type = 'success'): void
    {
        $this->dispatch('pos-toast', message: $message, type: $type);
    }

    /**
     * Render a sale's receipt into the print area, then the browser print dialog opens.
     * Buttons call window.posPrint(), which prints to the USB or Bluetooth printer instead when one is set (PrintsEscPos).
     */
    public function printReceipt(int $sellingId): void
    {
        if (! static::printableSelling($sellingId)) {
            $this->toast(__("Couldn't load the receipt"), 'danger');

            return;
        }

        $this->printCashDrawerId = null;
        $this->printSellingId = $sellingId;
        $this->dispatch('pos-print');
    }

    /** Render a shift report into the print area, then the browser print dialog opens. */
    public function printShiftReport(int $cashDrawerId): void
    {
        if (! $this->canReadShiftReport()) {
            $this->toast(__("Couldn't load the shift report"), 'danger');

            return;
        }

        $this->printSellingId = null;
        $this->printCashDrawerId = $cashDrawerId;
        $this->dispatch('pos-print');
    }
}
