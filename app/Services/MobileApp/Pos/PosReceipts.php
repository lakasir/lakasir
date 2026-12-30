<?php

namespace App\Services\MobileApp\Pos;

use App\Livewire\App\Support\Access;
use App\Models\Tenants\About;
use App\Models\Tenants\CashDrawer;
use App\Models\Tenants\PaymentMethod;
use App\Models\Tenants\Selling;
use App\Models\Tenants\SellingDetail;
use Illuminate\Support\Carbon;

/**
 * Receipts and shift reports for the mobile POS: which sale a user may print, and the
 * ESC/POS rows for resources/js/printer.js (same row format as POS v2's PrintsEscPos):
 * title, center, header, rule, pair {left, right}, text, footer.
 */
class PosReceipts
{
    public function __construct(private PosShift $shift) {}

    public function shopName(): string
    {
        return (string) (About::first()?->shop_name ?: config('app.name'));
    }

    /**
     * A sale with the relations its receipt prints.
     */
    public function selling(int $sellingId): ?Selling
    {
        return Selling::query()
            ->with([
                'sellingDetails.product:id,name',
                'user' => fn ($query) => $query->withTrashed()->select('id', 'name', 'email'),
                'paymentMethod',
                'member:id,name',
                'table',
            ])
            ->find($sellingId);
    }

    /**
     * Any sale with read selling, otherwise only the user's own.
     */
    public function printable(int $sellingId): ?Selling
    {
        $selling = $this->selling($sellingId);

        if (! $selling) {
            return null;
        }

        return Access::allows('read selling') || (int) $selling->user_id === (int) auth()->id() ? $selling : null;
    }

    public static function canReadShiftReport(): bool
    {
        return Access::allows('close cash drawer');
    }

    /**
     * @return array<string, mixed>|null
     */
    public function shiftReport(int $cashDrawerId): ?array
    {
        if (! self::canReadShiftReport()) {
            return null;
        }

        $drawer = CashDrawer::find($cashDrawerId);

        return $drawer ? $this->shift->summary($drawer) : null;
    }

    public function receiptTime(Selling $selling): ?Carbon
    {
        return $selling->date ? Carbon::parse($selling->date, 'UTC')->setTimezone($this->shift->timezone()) : null;
    }

    /**
     * @return list<array<string, string>>|null
     */
    public function escposReceipt(int $sellingId): ?array
    {
        $selling = $this->printable($sellingId);

        if (! $selling) {
            return null;
        }

        $about = About::first();
        $method = $selling->paymentMethod;
        $user = $selling->user;
        $at = $this->receiptTime($selling);
        $number = fn (float $v): string => rtrim(rtrim(number_format($v, 2, '.', ''), '0'), '.');

        $rows = [['t' => 'title', 'text' => $this->shopName()]];
        if ($about?->shop_location) {
            $rows[] = [
                't' => 'center',
                'text' => (string) $about->shop_location,
            ];
        }
        $rows[] = ['t' => 'header'];
        $rows[] = ['t' => 'rule'];
        $rows[] = $this->pair(__('Code'), (string) $selling->code);
        if ($at) {
            $rows[] = $this->pair(__('Date'), $at->format('d M Y H:i'));
        }
        if ($user) {
            $rows[] = $this->pair(__('Cashier'), (string) ($user->name ?: $user->email));
        }
        if ($selling->table) {
            $rows[] = $this->pair(__('Table'), (string) $selling->table->number);
        }
        if ($selling->member) {
            $rows[] = $this->pair(__('Member'), (string) $selling->member->name);
        }
        $rows[] = ['t' => 'rule'];

        /** @var SellingDetail $detail */
        foreach ($selling->sellingDetails as $detail) {
            $qty = (float) $detail->qty;
            $price = (float) $detail->price;
            $rows[] = [
                't' => 'text',
                'text' => (string) ($detail->product?->name ?? '#'.$detail->product_id),
            ];
            $rows[] = $this->pair('  '.$number($qty).' x '.price_format($qty > 0 ? $price / $qty : $price), price_format($price));
            if ($detail->note) {
                $rows[] = [
                    't' => 'text',
                    'text' => '  * '.$detail->note,
                ];
            }
            if ((float) $detail->discount_price > 0) {
                $rows[] = $this->pair('  '.__('Discount'), '-'.price_format((float) $detail->discount_price));
            }
        }
        $rows[] = ['t' => 'rule'];

        $rows[] = $this->pair(__('Subtotal'), price_format((float) $selling->sellingDetails->sum('price')));
        if ((float) $selling->total_discount_per_item > 0) {
            $rows[] = $this->pair(__('Discount per Item'), '-'.price_format((float) $selling->total_discount_per_item));
        }
        if ((float) $selling->discount_price > 0) {
            $label = __('Discount').($selling->voucher ? ' ('.__('Voucher').' '.$selling->voucher.')' : '');
            $rows[] = $this->pair($label, '-'.price_format((float) $selling->discount_price));
        }
        if ((float) $selling->tax_price > 0) {
            $rows[] = $this->pair(__('Tax').' ('.$number((float) $selling->tax).'%)', price_format((float) $selling->tax_price));
        }
        $rows[] = $this->pair(__('Total'), price_format((float) $selling->grand_total_price));
        $rows[] = ['t' => 'rule'];
        $rows[] = $this->pair(__('Paid'), price_format((float) $selling->payed_money));
        if (! $method || $method->type === PaymentMethod::TYPE_CASH) {
            $rows[] = $this->pair(__('Change'), price_format((float) $selling->money_changes));
        }
        if ($method) {
            $rows[] = $this->pair(__('Payment method'), (string) $method->name);
        }
        $rows[] = ['t' => 'rule'];
        $rows[] = ['t' => 'footer'];

        return $rows;
    }

    /**
     * @return list<array<string, string>>|null
     */
    public function escposShiftReport(int $cashDrawerId): ?array
    {
        $report = $this->shiftReport($cashDrawerId);

        if ($report === null) {
            return null;
        }

        $who = fn (?array $user): string => (string) ($user['name'] ?? '#'.($user['id'] ?? ''));

        $rows = [
            ['t' => 'title', 'text' => $this->shopName()],
            ['t' => 'rule'],
            ['t' => 'center', 'text' => mb_strtoupper(__('Shift report'))],
            ['t' => 'rule'],
            $this->pair(__('Shift'), '#'.$report['id']),
        ];
        if ($report['opened_at']) {
            $rows[] = $this->pair(__('Opened'), (string) $report['opened_at']);
        }
        if ($report['opened_by']) {
            $rows[] = $this->pair(__('Opened by'), $who($report['opened_by']));
        }
        if ($report['closed_at']) {
            $rows[] = $this->pair(__('Closed'), (string) $report['closed_at']);
        }
        if ($report['closed_by']) {
            $rows[] = $this->pair(__('Closed by'), $who($report['closed_by']));
        }
        $rows[] = ['t' => 'rule'];
        $rows[] = [
            't' => 'text',
            'text' => __('Cash in the till'),
        ];
        $rows[] = $this->pair(__('Starting cash'), price_format((float) $report['opening_cash']));
        $rows[] = $this->pair(__('Cash sales'), price_format((float) $report['cash_sales']));
        $rows[] = $this->pair(__('Cash in'), price_format((float) $report['cash_in']));
        $rows[] = $this->pair(__('Cash out'), '-'.price_format((float) $report['cash_out']));
        $rows[] = $this->pair(__('Expected cash'), price_format((float) $report['expected_cash']));
        $rows[] = $this->pair(__('Counted cash'), $report['counted_cash'] === null ? '-' : price_format((float) $report['counted_cash']));
        if ($report['difference'] !== null) {
            $rows[] = $this->pair(__('Difference'), $this->shift->signedMoney((float) $report['difference']));
        }
        $rows[] = ['t' => 'rule'];

        if (count($report['movements'])) {
            $rows[] = [
                't' => 'text',
                'text' => __('Cash in / out'),
            ];
            foreach ($report['movements'] as $movement) {
                $rows[] = $this->pair(
                    (string) $movement['reason'],
                    ($movement['type'] === 'out' ? '-' : '+').price_format((float) $movement['amount']),
                );
            }
            $rows[] = ['t' => 'rule'];
        }

        $rows[] = $this->pair(__('Number of sales'), (string) $report['sales_count']);
        $rows[] = $this->pair(__('Sales total'), price_format((float) $report['sales_total']));

        if (count($report['non_cash'])) {
            $rows[] = ['t' => 'rule'];
            $rows[] = [
                't' => 'text',
                'text' => __('Non-cash'),
            ];
            $rows[] = [
                't' => 'text',
                'text' => __('Not in the till — the provider settles it to your bank account.'),
            ];
            foreach ($report['non_cash'] as $row) {
                $rows[] = $this->pair(($row['name'] ?? __('Other')).' ('.$row['count'].')', price_format((float) $row['gross']));
                if ((float) $row['fee'] !== 0.0) {
                    $rows[] = $this->pair('  '.__('Fee'), price_format((float) $row['fee']));
                    $rows[] = $this->pair('  '.__('Net'), price_format((float) $row['net']));
                }
            }
        }

        $rows[] = ['t' => 'rule'];
        $rows[] = [
            't' => 'center',
            'text' => __('Printed').' '.now($this->shift->timezone())->translatedFormat('j M Y, H:i'),
        ];

        return $rows;
    }

    /**
     * @return array<string, string>
     */
    private function pair(string $left, string $right): array
    {
        return [
            't' => 'pair',
            'left' => $left,
            'right' => $right,
        ];
    }
}
