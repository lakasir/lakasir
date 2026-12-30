{{--
  Inline states of the local-first cashier (pos.js, appPos) that block or change a sale: no offline data yet, no open
  shift, an online-only order field removed when the connection went away. The offline explanation itself lives in the
  top bar badge's sheet (partials.outbox); there is no offline banner.
--}}
<p x-cloak x-show="ready && s.active && s.cart.dropped.length > 0" class="px-4 pt-2 text-xs text-pos-danger" data-test="offline-dropped">
  {{ __('The voucher or friend price of this order was removed: it needs a connection.') }}
</p>
<p x-cloak x-show="ready && s.foreign" class="px-4 py-3 text-center text-sm text-pos-danger" data-test="pos-foreign">
  {{ __('Another user or shop is signed in. Reload the page.') }}
</p>
<div x-cloak x-show="ready && !s.hasData" class="px-4 py-3 text-center text-sm text-pos-muted" data-test="offline-no-data">
  {{ __('This device has no offline data yet. Connect once and open the cashier to download the catalog.') }}
</div>
<div x-cloak x-show="ready && s.hasData && !s.foreign && !s.canSell" class="px-4 py-3 text-center text-sm text-pos-danger" data-test="offline-shift-closed">
  {{ __('No shift is open. Opening a shift needs a connection.') }}
</div>
