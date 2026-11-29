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
 * Receipt and shift report as rows for a USB ESC/POS printer (resources/js/printer.js, set on /member/printer).
 *
 * The browser asks for the rows with $wire.usbReceipt(id) / $wire.usbShiftReport(id) and window.posUsbPrint()
 * sends them; without a USB printer the page prints the HTML partials with the browser instead.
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
trait PrintsToUsb
{
    /** @return list<array<string, string>>|null */
    public function usbReceipt(int $sellingId): ?array
    {
        $selling = static::receiptSelling($sellingId);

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

        $rows[] = $this->usbPair(__('Code'), (string) $selling->code);
        if ($at) {
            $rows[] = $this->usbPair(__('Date'), $at->format('d M Y H:i'));
        }
        if ($user) {
            $rows[] = $this->usbPair(__('Cashier'), (string) ($user->name ?: $user->email));
        }
        if ($table) {
            $rows[] = $this->usbPair(__('Table'), (string) $table->number);
        }
        if ($member) {
            $rows[] = $this->usbPair(__('Member'), (string) $member->name);
        }
        $rows[] = ['t' => 'rule'];

        /** @var SellingDetail $detail */
        foreach ($selling->sellingDetails as $detail) {
            $qty = (float) $detail->qty;
            $price = (float) $detail->price;
            /** @var Product|null $product */
            $product = $detail->product;
            $rows[] = ['t' => 'text', 'text' => (string) ($product?->name ?? '#'.$detail->product_id)];
            $rows[] = $this->usbPair(
                '  '.$number($qty).' x '.price_format($price / max($qty, 0.0001)),
                price_format($price),
            );
            if ($detail->note) {
                $rows[] = ['t' => 'text', 'text' => '  * '.$detail->note];
            }
            if ((float) $detail->discount_price > 0) {
                $rows[] = $this->usbPair('  '.__('Discount'), '-'.price_format((float) $detail->discount_price));
            }
        }
        $rows[] = ['t' => 'rule'];

        $rows[] = $this->usbPair(__('Subtotal'), price_format((float) $selling->sellingDetails->sum('price')));
        if ((float) $selling->total_discount_per_item > 0) {
            $rows[] = $this->usbPair(__('Discount per Item'), '-'.price_format((float) $selling->total_discount_per_item));
        }
        if ((float) $selling->discount_price > 0) {
            $label = __('Discount').($selling->voucher ? ' ('.__('Voucher').' '.$selling->voucher.')' : '');
            $rows[] = $this->usbPair($label, '-'.price_format((float) $selling->discount_price));
        }
        if ((float) $selling->tax_price > 0) {
            $rows[] = $this->usbPair(
                __('Tax').' ('.$number((float) $selling->tax).'%)',
                price_format((float) $selling->tax_price),
            );
        }
        $rows[] = $this->usbPair(__('Total'), price_format((float) $selling->grand_total_price));
        $rows[] = ['t' => 'rule'];

        $rows[] = $this->usbPair(__('Paid'), price_format((float) $selling->payed_money));
        if (! $method || $method->type === PaymentMethod::TYPE_CASH) {
            $rows[] = $this->usbPair(__('Change'), price_format((float) $selling->money_changes));
        }
        if ($method) {
            $rows[] = $this->usbPair(__('Payment method'), (string) $method->name);
        }
        $rows[] = ['t' => 'rule'];
        $rows[] = ['t' => 'footer'];

        return $rows;
    }

    /** @return list<array<string, string>>|null */
    public function usbShiftReport(int $cashDrawerId): ?array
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
            $this->usbPair(__('Shift'), '#'.$report['id']),
        ];
        if ($report['opened_at']) {
            $rows[] = $this->usbPair(__('Opened'), (string) $report['opened_at']);
        }
        if ($report['opened_by']) {
            $rows[] = $this->usbPair(__('Opened by'), $who($report['opened_by']));
        }
        if ($report['closed_at']) {
            $rows[] = $this->usbPair(__('Closed'), (string) $report['closed_at']);
        }
        if ($report['closed_by']) {
            $rows[] = $this->usbPair(__('Closed by'), $who($report['closed_by']));
        }
        $rows[] = ['t' => 'rule'];

        $rows[] = $this->usbPair(__('Starting cash'), price_format((float) $report['opening_cash']));
        $rows[] = $this->usbPair(__('Cash sales'), price_format((float) $report['cash_sales']));
        $rows[] = $this->usbPair(__('Expected cash'), price_format((float) $report['expected_cash']));
        $rows[] = $this->usbPair(
            __('Counted cash'),
            $report['counted_cash'] === null ? '-' : price_format((float) $report['counted_cash']),
        );
        if ($report['difference'] !== null) {
            $rows[] = $this->usbPair(__('Difference'), $this->shiftSignedMoney((float) $report['difference']));
        }
        $rows[] = ['t' => 'rule'];

        $rows[] = $this->usbPair(__('Number of sales'), (string) $report['sales_count']);
        $rows[] = $this->usbPair(__('Sales total'), price_format((float) $report['sales_total']));

        if (count($report['payment_methods'])) {
            $rows[] = ['t' => 'rule'];
            $rows[] = ['t' => 'text', 'text' => __('By payment method')];
            foreach ($report['payment_methods'] as $method) {
                $rows[] = $this->usbPair(
                    ($method['name'] ?? __('Other')).' ('.$method['count'].')',
                    price_format((float) $method['total']),
                );
            }
        }

        $timezone = Profile::get()->timezone ?: (string) config('app.timezone');
        $rows[] = ['t' => 'rule'];
        $rows[] = ['t' => 'center', 'text' => __('Printed').' '.now($timezone)->translatedFormat('j M Y, H:i')];

        return $rows;
    }

    /** @return array<string, string> */
    protected function usbPair(string $left, string $right): array
    {
        return ['t' => 'pair', 'left' => $left, 'right' => $right];
    }
}
