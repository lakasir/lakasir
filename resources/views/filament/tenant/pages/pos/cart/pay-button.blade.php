{{--
  Pay / Continue to payment. Disabled while the cart is empty or orderIssues() is non-empty.
  startPayment() is the payment area's (it opens the `payment` sheet). Expects: $label, $blocked.
--}}
<button type="button" class="flex h-11 w-full items-center justify-center gap-2 bg-pos-primary px-4 font-semibold text-white disabled:opacity-50"
  @disabled($blocked) wire:loading.attr="disabled" wire:target="startPayment" @click="$wire.startPayment()"
  data-test="pos-pay">
  <x-filament::loading-indicator class="h-5 w-5" wire:loading wire:target="startPayment" />
  <span>{{ $label }}</span>
</button>
