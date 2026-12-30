<?php

namespace App\Livewire\App\Pos\Concerns;

use App\Features\Voucher as VoucherFeature;
use App\Livewire\App\Support\Access;
use App\Models\Tenants\Voucher;
use App\Services\MobileApp\Pos\PosCheckout;
use App\Services\VoucherService;
use Livewire\Attributes\Renderless;

/**
 * The server-only actions of the local-first cashier (resources/js/mobile/offline/pos.js calls them
 * with $wire while online). Each takes the browser's checkout input, prices it with SellingService
 * and answers plain data; nothing is stored. Offline the controls that use them are disabled.
 */
trait ServesLocalCart
{
    /**
     * @param  array<string, mixed>  $input
     * @return array{error?: string, voucher?: array{code: string, type: string, nominal: float, minimal_buying: float}}
     */
    #[Renderless]
    public function checkVoucher(string $code, array $input): array
    {
        if (! Access::allows(null, VoucherFeature::class)) {
            return ['error' => __('Vouchers are turned off for this store.')];
        }

        $code = trim($code);
        if ($code === '') {
            return ['error' => __('Enter a voucher code.')];
        }

        $totals = app(PosCheckout::class)->totals(array_merge($input, ['voucher' => null]));
        if (! $totals || $totals['products'] === []) {
            return ['error' => __('Add an item to the cart first.')];
        }

        $reason = app(VoucherService::class)->rejectionReason($code, (float) $totals['voucher_base_price']);
        if ($reason !== null) {
            return ['error' => $reason];
        }

        $voucher = Voucher::whereCode($code)->firstOrFail();

        return ['voucher' => [
            'code' => (string) $voucher->code,
            'type' => (string) $voucher->type,
            'nominal' => (float) $voucher->nominal,
            'minimal_buying' => (float) $voucher->minimal_buying,
        ]];
    }

    /**
     * Friend price: a custom total with a reason, checked by SellingService::friendPriceRefusal().
     *
     * @param  array<string, mixed>  $input
     * @return array{errors: array<string, string>, friend?: array{total: float, reason: string}}
     */
    #[Renderless]
    public function checkCustomTotal(float|int|string|null $amount, ?string $reason, array $input): array
    {
        if (! $this->allows('use friend price')) {
            return ['errors' => ['custom_total' => __('You are not allowed to use a friend price.')]];
        }

        $value = max(0.0, (float) preg_replace('/[^0-9.]/', '', str_replace(',', '', (string) ($amount ?? ''))));
        $reason = trim((string) $reason);
        $totals = app(PosCheckout::class)->totals(array_merge($input, [
            'friend_price' => false,
            'total_price' => null,
        ]));
        $normal = (float) ($totals['amount_due'] ?? 0);
        $cost = (float) ($totals['total_cost'] ?? 0);
        $errors = [];

        if ($value <= 0) {
            $errors['custom_total'] = __('The custom total must be more than 0.');
        } elseif ($value > $normal) {
            $errors['custom_total'] = __('A friend price cannot be more than the normal total.');
        } elseif ($cost > 0 && $value < $cost) {
            $errors['custom_total'] = __('A friend price cannot be below the cost price.');
        }

        if ($reason === '') {
            $errors['friend_reason'] = __('Enter a reason for the custom total.');
        } elseif (mb_strlen($reason) > 255) {
            $errors['friend_reason'] = __('The reason may not be longer than 255 characters.');
        }

        return $errors === [] ? [
            'errors' => [],
            'friend' => ['total' => $value, 'reason' => $reason],
        ] : ['errors' => $errors];
    }
}
