{{--
  Payment success (app.pos.success/{record}), local-first (pos.js, appPos): partials.success, the same markup as the
  success state of the catalog's payment modal. record: the client reference of the sale (or a sale id).
--}}
<div data-test="pos-success-page">
  <div wire:ignore x-data="appPos('success', @js($this->posOptions($sale)))" data-app-pos
    @app-pos-outbox.window="openSheet('pos-outbox')">
    @include('livewire.app.pos.partials.success')
    @include('livewire.app.pos.partials.outbox')
  </div>
  @include('livewire.app.pos.partials.print')
</div>
