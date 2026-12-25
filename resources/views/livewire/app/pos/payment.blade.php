{{--
  Payment on phones (app.pos.payment), local-first (pos.js, appPos): partials.payment, the same markup as the catalog's
  payment modal. Opened at 840px+ (or resized past it) the page is hidden and sends the cashier to app.pos?pay=1.
--}}
<div class="pos:invisible" data-test="pos-payment-page">
  <div wire:ignore x-data="appPos('payment', @js($this->posOptions()))" data-app-pos
    x-init="const wideCashier = () => wide && navigate(urls.pos + '?pay=1'); wideCashier(); $watch('wide', wideCashier)"
    @app-pos-outbox.window="openSheet('pos-outbox')">
    @include('livewire.app.pos.partials.payment')
    @include('livewire.app.pos.partials.cart-sheets')
    @include('livewire.app.pos.partials.outbox')
  </div>
</div>
