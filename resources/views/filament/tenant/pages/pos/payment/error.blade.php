{{-- Payment, error step: an unexpected failure. The cart is kept; Try again is in the footer (payment/flow). --}}
<div class="flex flex-col items-center gap-3 py-6 text-center" data-test="payment-error">
  <x-filament::icon icon="heroicon-o-exclamation-triangle" class="h-12 w-12 text-pos-danger" />
  <p class="text-pos-danger">{{ $this->paymentError ?: __('Something went wrong. Please try again.') }}</p>
</div>
