<?php

namespace App\Http\Controllers\MobileApp\Pos;

use App\Http\Controllers\Controller;
use App\Services\MobileApp\Offline\OfflineSnapshot;
use App\Services\MobileApp\Pos\PosCheckout;
use App\Services\MobileApp\Pos\PosException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

/**
 * POST /app/pos/checkout: the online payment of the local-first cashier. The browser sends its
 * cart as checkout input with a client reference; PosCheckout::store() runs SellingService::checkout()
 * (stock, shift, receivables) and a retry with the same reference returns the stored sale.
 *
 * 201 stored · 409 shift (no open drawer) · 422 refused (before sending) or rejected (the server
 * refused it; a changed total comes with the server totals). Nothing is stored unless 201.
 *
 * replay: the till already took this payment and got no clear answer. OfflineSync::replay() then stores
 * it at the total the customer paid, with its voucher, friend price and credit, and reports what changed.
 */
class CheckoutController extends Controller
{
    public function __invoke(Request $request, PosCheckout $checkout): JsonResponse
    {
        abort_unless(OfflineSnapshot::allowed(), 403);

        $data = $request->validate([
            'client_reference' => ['required', 'string', 'max:64', 'regex:/^[A-Za-z0-9-]+$/'],
            'input' => ['required', 'array'],
            'input.products' => ['required', 'array', 'min:1'],
        ]);
        $input = (array) $request->input('input');

        try {
            $selling = $checkout->store($input, $data['client_reference']);
        } catch (PosException $e) {
            return $this->json([
                'status' => 'refused',
                'message' => $e->getMessage(),
            ], 422);
        } catch (ValidationException $e) {
            $errors = $e->errors();

            if (array_key_exists('cash_drawer', $errors)) {
                return $this->json([
                    'status' => 'shift',
                    'message' => __('The shift was closed. Open a shift to continue selling.'),
                ], 409);
            }

            $messages = array_values(array_unique(array_merge(...array_values($errors))));
            $server = $checkout->totals($input);

            return $this->json([
                'status' => 'rejected',
                'total_changed' => array_key_exists('expected_total', $errors),
                'message' => $messages[0] ?? __('The sale was not accepted'),
                'messages' => $messages,
                'errors' => $errors,
                'server' => $server ? $checkout->snapshot($server) : null,
            ], 422);
        }

        return $this->json([
            'status' => 'stored',
            'selling' => $checkout->summary($selling),
        ], 201);
    }

    private function json(array $body, int $status): JsonResponse
    {
        return response()->json($body, $status)->header('Cache-Control', 'no-store, private');
    }
}
