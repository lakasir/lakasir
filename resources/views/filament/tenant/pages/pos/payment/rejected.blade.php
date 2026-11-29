{{-- Payment, rejected step: the server refused the sale. What the cashier saw next to the server totals. --}}
@php
  $rejection = $this->paymentRejection;
  $seen = $this->paymentSeen;
  $server = $rejection['server'] ?? [];
  $rate = (float) ($server['tax'] ?? 0);
  $rows = [
      [__('Subtotal'), $seen['subtotal'] ?? 0, $server['subtotal'] ?? 0, false],
      [__('Discount per items'), $seen['total_discount_per_item'] ?? 0, $server['total_discount_per_item'] ?? 0, false],
      [__('Discount'), $seen['discount_price'] ?? 0, $server['discount_price'] ?? 0, false],
      [__('Tax (:rate%)', ['rate' => rtrim(rtrim(number_format($rate, 2, '.', ''), '0'), '.')]), $seen['tax_price'] ?? 0, $server['tax_price'] ?? 0, false],
      [__('Total'), $seen['amount_due'] ?? 0, $server['amount_due'] ?? 0, true],
  ];
@endphp
<div class="flex flex-col gap-3" data-test="payment-rejected">
  <ul class="flex flex-col gap-1 text-pos-danger" data-test="payment-rejected-messages">
    @foreach ($rejection['messages'] ?? [] as $message)
      <li>{{ $message }}</li>
    @endforeach
  </ul>
  <p class="text-sm text-pos-muted">{{ __('Nothing was charged. Go back to the cart, check it, and pay again.') }}</p>

  <table class="w-full text-sm">
    <thead>
      <tr class="text-pos-muted">
        <th></th>
        <th class="py-1 text-right font-normal">{{ __('You saw') }}</th>
        <th class="py-1 text-right font-normal">{{ __('On the server') }}</th>
      </tr>
    </thead>
    <tbody>
      @foreach ($rows as [$label, $saw, $actual, $bold])
        <tr @class(['font-bold text-base' => $bold])>
          <td @class(['py-1.5', 'text-pos-muted' => !$bold])>{{ $label }}</td>
          <td class="pos-num py-1.5 text-right" x-text="posMoney({{ (float) $saw }})"></td>
          <td @class(['pos-num py-1.5 text-right', 'text-pos-danger' => abs((float) $saw - (float) $actual) > 0.009])
            data-test="payment-server-{{ $loop->index }}" x-text="posMoney({{ (float) $actual }})"></td>
        </tr>
      @endforeach
    </tbody>
  </table>
</div>
