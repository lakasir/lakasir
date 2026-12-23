<?php

namespace App\Filament\Tenant\Pages\POS\Concerns;

use App\Models\Tenants\About;
use App\Models\Tenants\Member;
use App\Models\Tenants\PaymentMethod;
use App\Models\Tenants\Product;
use App\Models\Tenants\Profile;
use App\Models\Tenants\SellingDetail;
use App\Models\Tenants\Table;
use App\Models\Tenants\User;
use Illuminate\Support\Carbon;

/**
 * Receipt and shift report as rows for an ESC/POS printer, USB or Bluetooth BLE (resources/js/printer.js,
 * chosen on /member/printer).
 *
 * The browser asks for the rows with $wire.escposReceipt(id) / $wire.escposShiftReport(id) and
 * window.posDirectPrint() sends them; without a printer the page prints the HTML partials with the browser instead.
 * Rows mirror receipt/receipt.blade.php and shift/report.blade.php, already formatted (money, dates):
 *
 *   ['t' => 'title', 'text' => …]                  shop name, large and centred
 *   ['t' => 'center', 'text' => …]                 centred line
 *   ['t' => 'header']                               the printer's own header text (browser setting)
 *   ['t' => 'rule']                                 dashed line
 *   ['t' => 'pair', 'left' => …, 'right' => …]      label on the left, value on the right
 *   ['t' => 'text', 'text' => …]                    plain line
 *   ['t' => 'footer']                               the printer's own footer text, or "Thank you!"
 */
trait PrintsEscPos
{
    /** @return list<array<string, string>>|null */
    public function escposReceipt(int $sellingId): ?array
    {
        $selling = static::printableSelling($sellingId);

        if (! $selling) {
            return null;
        }

        $about = About::first();
        /** @var PaymentMethod|null $method */
        $method = $selling->paymentMethod;
        /** @var User|null $user */
        $user = $selling->user;
        /** @var Table|null $table */
        $table = $selling->table;
        /** @var Member|null $member */
        $member = $selling->member;
        $at = $selling->date ? Carbon::parse($selling->date, 'UTC')->setTimezone(static::historyTimezone()) : null;
        $number = fn (float $v): string => rtrim(rtrim(number_format($v, 2, '.', ''), '0'), '.');

        $rows = [['t' => 'title', 'text' => (string) ($about?->shop_name ?: config('app.name'))]];
        if ($about?->shop_location) {
            $rows[] = ['t' => 'center', 'text' => (string) $about->shop_location];
        }
        $rows[] = ['t' => 'header'];
        $rows[] = ['t' => 'rule'];

        $rows[] = $this->escposPair(__('Code'), (string) $selling->code);
        if ($at) {
            $rows[] = $this->escposPair(__('Date'), $at->format('d M Y H:i'));
        }
        if ($user) {
            $rows[] = $this->escposPair(__('Cashier'), (string) ($user->name ?: $user->email));
        }
        if ($table) {
            $rows[] = $this->escposPair(__('Table'), (string) $table->number);
        }
        if ($member) {
            $rows[] = $this->escposPair(__('Member'), (string) $member->name);
        }
        $rows[] = ['t' => 'rule'];

        /** @var SellingDetail $detail */
        foreach ($selling->sellingDetails as $detail) {
            $qty = (float) $detail->qty;
            $price = (float) $detail->price;
            /** @var Product|null $product */
            $product = $detail->product;
            $rows[] = ['t' => 'text', 'text' => (string) ($product?->name ?? '#'.$detail->product_id)];
            $rows[] = $this->escposPair(
                '  '.$number($qty).' x '.price_format($price / max($qty, 0.0001)),
                price_format($price),
            );
            if ($detail->note) {
                $rows[] = ['t' => 'text', 'text' => '  * '.$detail->note];
            }
            if ((float) $detail->discount_price > 0) {
                $rows[] = $this->escposPair('  '.__('Discount'), '-'.price_format((float) $detail->discount_price));
            }
        }
        $rows[] = ['t' => 'rule'];

        $rows[] = $this->escposPair(__('Subtotal'), price_format((float) $selling->sellingDetails->sum('price')));
        if ((float) $selling->total_discount_per_item > 0) {
            $rows[] = $this->escposPair(__('Discount per Item'), '-'.price_format((float) $selling->total_discount_per_item));
        }
        if ((float) $selling->discount_price > 0) {
            $label = __('Discount').($selling->voucher ? ' ('.__('Voucher').' '.$selling->voucher.')' : '');
            $rows[] = $this->escposPair($label, '-'.price_format((float) $selling->discount_price));
        }
        if ((float) $selling->tax_price > 0) {
            $rows[] = $this->escposPair(
                __('Tax').' ('.$number((float) $selling->tax).'%)',
                price_format((float) $selling->tax_price),
            );
        }
        $rows[] = $this->escposPair(__('Total'), price_format((float) $selling->grand_total_price));
        $rows[] = ['t' => 'rule'];

        $rows[] = $this->escposPair(__('Paid'), price_format((float) $selling->payed_money));
        if (! $method || $method->type === PaymentMethod::TYPE_CASH) {
            $rows[] = $this->escposPair(__('Change'), price_format((float) $selling->money_changes));
        }
        if ($method) {
            $rows[] = $this->escposPair(__('Payment method'), (string) $method->name);
        }
        $rows[] = ['t' => 'rule'];
        $rows[] = ['t' => 'footer'];

        return $rows;
    }

    /** @return list<array<string, string>>|null */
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
            $this->escposPair(__('Shift'), '#'.$report['id']),
        ];
        if ($report['opened_at']) {
            $rows[] = $this->escposPair(__('Opened'), (string) $report['opened_at']);
        }
        if ($report['opened_by']) {
            $rows[] = $this->escposPair(__('Opened by'), $who($report['opened_by']));
        }
        if ($report['closed_at']) {
            $rows[] = $this->escposPair(__('Closed'), (string) $report['closed_at']);
        }
        if ($report['closed_by']) {
            $rows[] = $this->escposPair(__('Closed by'), $who($report['closed_by']));
        }
        $rows[] = ['t' => 'rule'];
        $rows[] = ['t' => 'text', 'text' => __('Cash in the till')];
        $rows[] = $this->escposPair(__('Starting cash'), price_format((float) $report['opening_cash']));
        $rows[] = $this->escposPair(__('Cash sales'), price_format((float) $report['cash_sales']));
        $rows[] = $this->escposPair(__('Cash in'), price_format((float) $report['cash_in']));
        $rows[] = $this->escposPair(__('Cash out'), '-'.price_format((float) $report['cash_out']));
        $rows[] = $this->escposPair(__('Expected cash'), price_format((float) $report['expected_cash']));
        $rows[] = $this->escposPair(
            __('Counted cash'),
            $report['counted_cash'] === null ? '-' : price_format((float) $report['counted_cash']),
        );
        if ($report['difference'] !== null) {
            $rows[] = $this->escposPair(__('Difference'), $this->shiftSignedMoney((float) $report['difference']));
        }
        $rows[] = ['t' => 'rule'];

        if (count($report['movements'])) {
            $rows[] = ['t' => 'text', 'text' => __('Cash in / out')];
            foreach ($report['movements'] as $movement) {
                $rows[] = $this->escposPair(
                    (string) $movement['reason'],
                    ($movement['type'] === 'out' ? '-' : '+').price_format((float) $movement['amount']),
                );
            }
            $rows[] = ['t' => 'rule'];
        }

        $rows[] = $this->escposPair(__('Number of sales'), (string) $report['sales_count']);
        $rows[] = $this->escposPair(__('Sales total'), price_format((float) $report['sales_total']));

        if (count($report['non_cash'])) {
            $rows[] = ['t' => 'rule'];
            $rows[] = ['t' => 'text', 'text' => __('Non-cash')];
            $rows[] = ['t' => 'text', 'text' => __('Not in the till — the provider settles it to your bank account.')];
            foreach ($report['non_cash'] as $row) {
                $rows[] = $this->escposPair(
                    ($row['name'] ?? __('Other')).' ('.$row['count'].')',
                    price_format((float) $row['gross']),
                );
                if ((float) $row['fee'] !== 0.0) {
                    $rows[] = $this->escposPair('  '.__('Fee'), price_format((float) $row['fee']));
                    $rows[] = $this->escposPair('  '.__('Net'), price_format((float) $row['net']));
                }
            }
        }

        $timezone = Profile::get()->timezone ?: (string) config('app.timezone');
        $rows[] = ['t' => 'rule'];
        $rows[] = ['t' => 'center', 'text' => __('Printed').' '.now($timezone)->translatedFormat('j M Y, H:i')];

        return $rows;
    }

    /** @return array<string, string> */
    protected function escposPair(string $left, string $right): array
    {
        return ['t' => 'pair', 'left' => $left, 'right' => $right];
    }
}
