<?php

namespace App\Filament\Tenant\Pages;

use App\Filament\Tenant\Pages\POS\Concerns\BrowsesCatalog;
use App\Filament\Tenant\Pages\POS\Concerns\BrowsesHistory;
use App\Filament\Tenant\Pages\POS\Concerns\EditsOrder;
use App\Filament\Tenant\Pages\POS\Concerns\InteractsWithCart;
use App\Filament\Tenant\Pages\POS\Concerns\ManagesShift;
use App\Filament\Tenant\Pages\POS\Concerns\TakesPayment;
use App\Models\Tenants\About;
use App\Models\Tenants\Profile;
use App\Models\Tenants\Setting;
use App\Traits\HasTranslatableResource;
use Filament\Pages\Page;

/**
 * POS v2: the cashier screen that matches the mobile POS app.
 *
 * One Livewire page, split by area into traits under POS\Concerns. Each trait
 * owns its state, actions and the partials under views/filament/tenant/pages/pos/<area>/.
 * Server logic (totals, checkout, cash drawer, vouchers) stays in the services;
 * this page only gathers input and shows their answers.
 */
class POS extends Page
{
    use BrowsesCatalog;
    use BrowsesHistory;
    use EditsOrder;
    use HasTranslatableResource;
    use InteractsWithCart;
    use ManagesShift;
    use TakesPayment;

    public static ?string $label = 'POS V2';

    protected static ?string $navigationIcon = 'heroicon-o-bolt';

    protected static string $view = 'filament.tenant.pages.pos.index';

    protected static string $layout = 'filament-panels::components.layout.base';

    public string $currency = 'IDR';

    public string $locale = 'en';

    /** Selling to print (receipt partial in the print area), set by printReceipt(). */
    public ?int $printSellingId = null;

    /** Cash drawer to print (shift report partial in the print area), set by printShiftReport(). */
    public ?int $printCashDrawerId = null;

    public static function canAccess(): bool
    {
        return can('create selling');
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

    /** Render a sale's receipt into the print area, then the browser print dialog opens. */
    public function printReceipt(int $sellingId): void
    {
        $this->printCashDrawerId = null;
        $this->printSellingId = $sellingId;
        $this->dispatch('pos-print');
    }

    /** Render a shift report into the print area, then the browser print dialog opens. */
    public function printShiftReport(int $cashDrawerId): void
    {
        $this->printSellingId = null;
        $this->printCashDrawerId = $cashDrawerId;
        $this->dispatch('pos-print');
    }
}
