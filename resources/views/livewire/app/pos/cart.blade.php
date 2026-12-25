{{--
  Cart on phones (app.pos.cart), local-first (pos.js, appPos): partials.cart + its sheets, the same markup as the
  catalog's pane. Opened at 840px+ (or resized past it) the page is hidden and sends the cashier to app.pos.
--}}
<div class="pos:invisible" data-test="pos-cart-page">
  <div wire:ignore x-data="appPos('cart', @js($this->posOptions()))" data-app-pos
    x-init="const wideCashier = () => wide && navigate(urls.pos); wideCashier(); $watch('wide', wideCashier)"
    @app-pos-outbox.window="openSheet('pos-outbox')">
    @include('livewire.app.pos.partials.cart')
    @include('livewire.app.pos.partials.cart-sheets')
    @include('livewire.app.pos.partials.menu')
    @include('livewire.app.pos.partials.outbox')
  </div>
  @include('livewire.app.shift.partials.reminder')
</div>
