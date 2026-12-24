{{--
  POS right pane (Pos\Pane), from 840px on app.pos. The pane holds the cart; Pay opens the payment modal over the
  POS (centred dialog), which then shows the recorded sale; closing it (×, Escape, backdrop, New sale) returns to the
  cart. Hidden on phones, where the cart bar opens app.pos.cart instead. The step components render their own header
  (x-ui.top-bar inline) and docked action bar.
--}}
<div x-on:app-pos-cart-changed.window="if (wide) $wire.cartChanged()" data-test="pos-pane-root">
  <aside
    class="fixed bottom-0 right-0 top-[calc(var(--app-topbar-height)+env(safe-area-inset-top))] z-[35] hidden w-[var(--pos-pane-width)] flex-col border-l border-pos-border bg-pos-surface pos:flex print:static print:block print:w-auto print:border-0"
    aria-label="{{ __('Cart') }}" data-test="pos-pane" data-step="{{ $step }}">
    <livewire:app.pos.cart pane :key="'pos-pane-cart-' . $version" />
  </aside>

  @if ($step !== 'cart')
    <div class="fixed inset-0 z-[45] hidden items-center justify-center p-6 pos:flex print:static print:block print:p-0" role="dialog"
      aria-modal="true" aria-label="{{ $step === 'success' ? __('Payment successful!') : __('Payment') }}"
      @keydown.escape.window="if (sheet === null) $wire.show('cart')" data-test="pos-pay-modal" data-step="{{ $step }}">
      <div class="absolute inset-0 bg-black/40 print:hidden" @click="if (sheet === null) $wire.show('cart')"></div>
      <div class="relative flex h-[min(90dvh,820px)] w-full max-w-[560px] flex-col bg-pos-surface shadow-xl print:h-auto print:shadow-none" data-app-dialog-panel>
        @if ($step === 'payment')
          <livewire:app.pos.payment pane :key="'pos-pane-payment-' . $version" />
        @else
          <livewire:app.pos.success pane :record="$sale" :key="'pos-pane-success-' . $version" />
        @endif
      </div>
    </div>
  @endif
</div>
