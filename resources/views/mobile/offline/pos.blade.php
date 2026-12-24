{{--
  The offline till over a POS screen: @include('mobile.offline.pos', ['screen' => 'catalog' | 'cart' | 'payment' | 'success']).
  Hidden while online. Shown when $store.appOffline.active (no network, or a Livewire request failed), or as the
  unsent-sales list (#offline-outbox, window event app-offline-outbox). Alpine + IndexedDB only (resources/js/mobile/offline).
  The script tag outside wire:ignore carries the current server cart, re-rendered on every Livewire update.
--}}
@php
  $offlineCart = auth()->check() && \App\Services\MobileApp\Offline\OfflineSnapshot::allowed()
      ? app(\App\Services\MobileApp\Offline\OfflineSnapshot::class)->cart()
      : null;
@endphp
@if ($offlineCart !== null)
  <script type="application/json" data-app-offline-cart>@json($offlineCart)</script>
@endif
<div wire:ignore data-app-offline-pos x-data>
  <template x-if="$store.appOffline">
    <div x-data="appOfflinePos(@js($screen ?? 'catalog'))" @app-offline-outbox.window="outboxOpen = true">
      <div x-cloak x-show="visible" class="fixed inset-0 z-50 flex flex-col bg-pos-page text-pos-text"
        data-test="offline-pos">
        <header class="border-b border-pos-border bg-pos-surface pt-safe-top">
          <div class="mx-auto flex h-14 max-w-5xl items-center gap-2 px-3">
            <button type="button" x-show="outboxOpen" @click="closeOutbox()"
              class="flex h-10 w-10 shrink-0 items-center justify-center text-pos-muted hover:text-pos-text"
              aria-label="{{ __('Back') }}">
              <x-ui.icon name="heroicon-m-arrow-left" class="h-5 w-5" />
            </button>
            <button type="button" x-show="!outboxOpen && view !== 'catalog' && view !== 'done'"
              @click="view = view === 'pay' ? 'cart' : 'catalog'"
              class="flex h-10 w-10 shrink-0 items-center justify-center text-pos-muted hover:text-pos-text"
              aria-label="{{ __('Back') }}">
              <x-ui.icon name="heroicon-m-arrow-left" class="h-5 w-5" />
            </button>
            <div class="min-w-0 flex-1 px-1">
              <h1 class="truncate text-base font-semibold leading-tight"
                x-text="outboxOpen ? @js(__('Unsent sales')) : @js(__('Offline cashier'))"></h1>
              <p class="truncate text-xs text-pos-muted" x-text="s.shop.name || ''"></p>
            </div>
            <x-ui.badge color="danger" x-show="!s.online" data-test="offline-status">{{ __('Offline') }}</x-ui.badge>
            <x-ui.badge color="success" x-show="s.online">{{ __('Online') }}</x-ui.badge>
            <button type="button" x-show="!outboxOpen" @click="outboxOpen = true"
              class="inline-flex h-10 shrink-0 items-center gap-1 px-2 text-sm font-semibold text-pos-muted hover:text-pos-text"
              data-test="offline-outbox-open">
              <x-ui.icon name="heroicon-m-cloud-arrow-up" class="h-5 w-5" />
              <span class="pos-num" x-text="s.unsent"></span>
            </button>
          </div>
        </header>

        <div x-show="s.active && !outboxOpen" class="border-b border-pos-border bg-pos-primary-soft px-4 py-2 text-sm"
          data-test="offline-notice">
          <div class="mx-auto max-w-5xl space-y-1">
            <p x-show="!s.online">{{ __('No connection. Sales are saved on this device and sent when the connection is back.') }}</p>
            <div x-show="s.online" class="flex items-center gap-2">
              <p class="flex-1">{{ __('The connection is back.') }}</p>
              <x-ui.button size="sm" @click="backOnline()" data-test="offline-back-online">{{ __('Back to the online cashier') }}</x-ui.button>
            </div>
            <p class="text-xs text-pos-muted">{{ __('Online only: vouchers, credit sales, QRIS, friend price, delivery channels, opening or closing a shift, sales history.') }}</p>
            <p x-show="s.cart.dropped.length > 0" class="text-xs text-pos-danger">{{ __('The voucher, friend price or delivery channel of this order was removed: it needs a connection.') }}</p>
          </div>
        </div>

        <div class="flex min-h-0 flex-1">
        <div class="min-w-0 flex-1 overflow-y-auto" x-show="wide || !(!outboxOpen && (s.canSell || view === 'done') && (wide || view !== 'catalog'))">
          <div class="app-pos-catalog mx-auto w-full max-w-5xl pos:max-w-none">

            <template x-if="outboxOpen">
              <div class="space-y-3 p-4" data-test="offline-outbox">
                <div class="flex items-center gap-2">
                  <p class="flex-1 text-sm text-pos-muted" x-show="s.unsent > 0"
                    x-text="s.t(':count unsent', { count: s.unsent })"></p>
                  <p class="flex-1 text-sm text-pos-muted" x-show="s.unsent === 0">{{ __('Every offline sale has been sent.') }}</p>
                  <x-ui.button size="sm" variant="secondary" icon="heroicon-m-arrow-path" @click="s.sync()"
                    x-bind:disabled="s.syncing || !s.online" data-test="offline-sync-now">{{ __('Send now') }}</x-ui.button>
                </div>
                <p x-show="s.authNeeded" class="text-sm text-pos-danger">{{ __('Sign in again to send the unsent sales.') }}</p>
                <template x-for="sale in s.outbox" :key="sale.client_reference">
                  <div class="border border-pos-border bg-pos-surface p-3" :data-test="'offline-sale-' + sale.status">
                    <div class="flex items-start gap-2">
                      <div class="min-w-0 flex-1">
                        <p class="truncate text-sm font-semibold" x-text="sale.result?.selling?.code || sale.local.number"></p>
                        <p class="text-xs text-pos-muted" x-text="new Date(sale.created_at).toLocaleString()"></p>
                      </div>
                      <span class="pos-num text-sm font-semibold" x-text="money(sale.result?.selling?.amount_due ?? sale.local.totals.amount_due)"></span>
                      <span class="inline-flex shrink-0 items-center gap-1 bg-pos-fill px-2 py-0.5 text-xs font-semibold"
                        :class="{
                            'text-pos-success': statusColor(sale.status) === 'success',
                            'text-pos-warning': statusColor(sale.status) === 'warning',
                            'text-pos-danger': statusColor(sale.status) === 'danger',
                        }"
                        x-text="statusLabel(sale.status)"></span>
                    </div>
                    <p x-show="sale.status === 'held' || sale.status === 'rejected'" class="mt-2 text-sm text-pos-danger"
                      x-text="sale.result?.message || ''"></p>
                    <ul x-show="errorList(sale).length > 1" class="mt-1 space-y-1 text-xs text-pos-danger">
                      <template x-for="message in errorList(sale)"><li x-text="message"></li></template>
                    </ul>
                    <ul x-show="(sale.result?.differences || []).length > 0" class="mt-2 space-y-1 text-sm text-pos-warning">
                      <template x-for="difference in sale.result?.differences || []"><li x-text="differenceText(difference)"></li></template>
                    </ul>
                    <div class="mt-2 flex flex-wrap gap-2">
                      <x-ui.button size="sm" variant="ghost" icon="heroicon-m-printer" @click="print(sale)">{{ __('Print') }}</x-ui.button>
                      <x-ui.button size="sm" variant="secondary" icon="heroicon-m-arrow-path"
                        x-show="sale.status === 'held' || sale.status === 'rejected'" @click="s.retry(sale.client_reference)"
                        x-bind:disabled="!s.online">{{ __('Try again') }}</x-ui.button>
                      <x-ui.button size="sm" variant="ghost" class="text-pos-danger" icon="heroicon-m-trash"
                        x-show="sale.status === 'held' || sale.status === 'rejected' || sale.status === 'pending'"
                        @click="confirm({{ \Illuminate\Support\Js::from(__('Discard this sale? It was not stored on the server.')) }}) && s.discard(sale.client_reference)">{{ __('Discard') }}</x-ui.button>
                      <a x-show="sale.result?.selling?.url" :href="sale.result?.selling?.url"
                        class="inline-flex h-9 items-center px-3 text-sm font-semibold text-pos-primary">{{ __('View receipt') }}</a>
                    </div>
                  </div>
                </template>
              </div>
            </template>

            <template x-if="!outboxOpen && !s.hasData">
              <div class="p-6 text-center text-sm text-pos-muted" data-test="offline-no-data">
                {{ __('This device has no offline data yet. Connect once and open the cashier to download the catalog.') }}
              </div>
            </template>

            <template x-if="!outboxOpen && s.hasData && !s.canSell">
              <div class="p-6 text-center text-sm text-pos-muted" data-test="offline-shift-closed">
                {{ __('No shift is open. Opening a shift needs a connection.') }}
              </div>
            </template>

            <template x-if="!outboxOpen && s.canSell && (view === 'catalog' || wide)">
              <div data-test="offline-catalog">
                <div class="sticky top-0 z-10 space-y-3 border-b border-pos-border bg-pos-page px-4 pb-3 pt-3">
                  <label class="relative block">
                    <x-ui.icon name="heroicon-m-magnifying-glass"
                      class="pointer-events-none absolute left-3 top-1/2 h-5 w-5 -translate-y-1/2 text-pos-muted" />
                    <input type="search" autocomplete="off" enterkeyhint="search" x-model="search"
                      @keydown.enter.prevent="submitSearch()" placeholder="{{ __('Search (SKU, name, barcode)') }}"
                      class="h-11 w-full rounded-full border border-pos-border bg-pos-fill pl-10 pr-10 text-sm text-pos-text placeholder:text-pos-muted focus:border-pos-primary focus:ring-0"
                      data-test="offline-search" />
                  </label>
                  <div class="-mx-4 flex gap-2 overflow-x-auto px-4">
                    <button type="button" @click="category = ''"
                      class="inline-flex h-9 shrink-0 items-center whitespace-nowrap px-4 text-sm"
                      :class="category === '' ? 'bg-pos-primary font-semibold text-white' : 'bg-pos-fill text-pos-muted'">{{ __('All') }}</button>
                    <template x-for="item in s.categories" :key="item.id">
                      <button type="button" @click="category = String(item.id)"
                        class="inline-flex h-9 shrink-0 items-center whitespace-nowrap px-4 text-sm"
                        :class="category === String(item.id) ? 'bg-pos-primary font-semibold text-white' : 'bg-pos-fill text-pos-muted'"
                        x-text="item.name"></button>
                    </template>
                  </div>
                </div>
                <div class="app-pos-grid grid grid-cols-2 gap-3 p-4 sm:grid-cols-3">
                  <template x-for="product in shown" :key="product.id">
                    <div class="flex flex-col border border-pos-border bg-pos-surface" :data-test="'offline-product-' + product.id">
                      <button type="button" @click="openDetail(product)"
                        class="relative aspect-[4/3] w-full overflow-hidden bg-pos-primary-soft"
                        :class="sellable(product) ? '' : 'opacity-60 grayscale'">
                        <span class="absolute inset-0 flex items-center justify-center text-3xl font-bold text-pos-primary"
                          x-text="(String(product.name).trim()[0] || '?').toUpperCase()"></span>
                        <template x-if="product.image">
                          <img :src="product.image" alt="" loading="lazy" class="absolute inset-0 h-full w-full object-cover" onerror="this.remove()" />
                        </template>
                        <span class="absolute left-1 top-1">
                          <span x-show="inCart(product.id) > 0" class="inline-flex shrink-0 items-center gap-1 bg-pos-primary-soft px-2 py-0.5 text-xs font-semibold text-pos-primary"
                            x-text="qty(inCart(product.id)) + ' ✓'"></span>
                          <span x-show="inCart(product.id) === 0 && !sellable(product)" class="inline-flex shrink-0 items-center gap-1 bg-pos-danger px-2 py-0.5 text-xs font-semibold text-white">{{ __('Out of stock') }}</span>
                          <span x-show="inCart(product.id) === 0 && sellable(product) && s.settings.features.show_stock && product.tracks_stock"
                            class="inline-flex shrink-0 items-center gap-1 bg-pos-fill px-2 py-0.5 text-xs font-semibold text-pos-muted" x-text="stockLabel(product)"></span>
                        </span>
                      </button>
                      <div class="flex flex-1 items-end gap-2 p-2">
                        <button type="button" class="min-w-0 flex-1 text-left" @click="openDetail(product)">
                          <span class="block truncate text-sm font-semibold" x-text="product.name"></span>
                          <span class="pos-num block truncate text-sm font-semibold text-pos-primary" x-text="money(product.selling_price)"></span>
                        </button>
                        <button type="button" @click="quickAdd(product)" x-bind:disabled="!sellable(product)"
                          class="inline-flex h-9 w-9 shrink-0 items-center justify-center rounded-full bg-pos-primary text-white disabled:opacity-50"
                          aria-label="{{ __('Add to Cart') }}" :data-test="'offline-add-' + product.id">
                          <x-ui.icon name="heroicon-m-plus" class="h-5 w-5" />
                        </button>
                      </div>
                    </div>
                  </template>
                </div>
                <p x-show="matches.length === 0" class="p-6 text-center text-sm text-pos-muted">{{ __('Nothing matches your search') }}</p>
                <p x-show="matches.length > shown.length" class="px-4 pb-4 text-center text-xs text-pos-muted">{{ __('Search to see more products.') }}</p>
              </div>
            </template>

          </div>
        </div>
        <aside x-show="!outboxOpen && (s.canSell || view === 'done') && (wide || view !== 'catalog')"
          class="min-w-0 flex-1 overflow-y-auto pos:w-[var(--pos-pane-width)] pos:flex-none pos:border-l pos:border-pos-border pos:bg-pos-surface"
          data-test="offline-pane">
          <div class="mx-auto w-full max-w-5xl">
            <template x-if="!outboxOpen && s.canSell && (view === 'cart' || (wide && view === 'catalog'))">
              <div class="space-y-4 p-4" data-test="offline-cart">
                <p x-show="s.cart.lines.length === 0" class="p-6 text-center text-sm text-pos-muted">{{ __('The cart is empty') }}</p>
                <div x-show="s.cart.lines.length > 0" class="divide-y divide-pos-border border border-pos-border bg-pos-surface">
                  <template x-for="(line, i) in s.cart.lines" :key="line.key">
                    <div class="flex items-center gap-2 p-3" :class="lineIssue(i) ? 'text-pos-danger' : ''">
                      <button type="button" class="min-w-0 flex-1 text-left" @click="openLine(line)">
                        <span class="block truncate text-sm font-semibold" x-text="lineName(line)"></span>
                        <span class="pos-num block text-sm text-pos-muted" x-text="money(lineTotal(line, i)) + (line.discount_price > 0 ? ' − ' + money(line.discount_price) : '')"></span>
                        <span x-show="line.note" class="block truncate text-xs text-pos-muted" x-text="line.note"></span>
                      </button>
                      <button type="button" class="flex h-9 w-9 items-center justify-center border border-pos-border"
                        @click="report(s.setQty(line.key, line.qty - 1))" aria-label="−">
                        <x-ui.icon name="heroicon-m-minus" class="h-4 w-4" />
                      </button>
                      <span class="pos-num w-8 text-center text-sm font-semibold" x-text="qty(line.qty)"></span>
                      <button type="button" class="flex h-9 w-9 items-center justify-center border border-pos-border"
                        @click="report(s.setQty(line.key, line.qty + 1))" aria-label="+" :data-test="'offline-inc-' + line.product_id">
                        <x-ui.icon name="heroicon-m-plus" class="h-4 w-4" />
                      </button>
                    </div>
                  </template>
                </div>

                <div x-show="s.cart.lines.length > 0" class="space-y-3 border border-pos-border bg-pos-surface p-3">
                  <template x-if="s.settings.features.members">
                    <div>
                      <p class="mb-2 text-sm font-medium">{{ __('Member') }}</p>
                      <div x-show="s.cart.order.member_id" class="flex items-center gap-2">
                        <span class="flex-1 text-sm" x-text="memberName(s.cart.order.member_id)"></span>
                        <x-ui.button size="sm" variant="ghost" @click="s.setOrder({ member_id: null })">{{ __('Remove') }}</x-ui.button>
                      </div>
                      <div x-show="!s.cart.order.member_id">
                        <input type="search" x-model="memberSearch" @focus="memberOpen = true" placeholder="{{ __('Search member') }}"
                          class="h-11 w-full border border-pos-input-border bg-pos-surface px-3 text-sm focus:border-pos-primary focus:ring-0" />
                        <div x-show="memberOpen && memberSearch.trim() !== ''" class="max-h-60 divide-y divide-pos-border overflow-y-auto border border-pos-border">
                          <template x-for="member in filteredMembers" :key="member.id">
                            <button type="button" class="block w-full px-3 py-2 text-left text-sm hover:bg-pos-fill"
                              @click="s.setOrder({ member_id: member.id }); memberSearch = ''; memberOpen = false"
                              x-text="member.name + (member.code ? ' · ' + member.code : '')"></button>
                          </template>
                        </div>
                      </div>
                    </div>
                  </template>
                  <template x-if="s.tables.length > 0">
                    <label class="block">
                      <span class="mb-2 block text-sm font-medium">{{ __('Table') }}</span>
                      <select class="h-11 w-full border border-pos-input-border bg-pos-surface px-3 text-sm focus:border-pos-primary focus:ring-0"
                        :value="s.cart.order.table_id || ''" @change="s.setOrder({ table_id: $event.target.value ? Number($event.target.value) : null })">
                        <option value="">—</option>
                        <template x-for="table in s.tables" :key="table.id">
                          <option :value="table.id" x-text="table.number" :selected="Number(s.cart.order.table_id) === Number(table.id)"></option>
                        </template>
                      </select>
                    </label>
                  </template>
                  <template x-if="s.settings.features.discount">
                    <div x-data="{
                        get orderDiscount() { return s.cart.order.discount_price || '' },
                        set orderDiscount(v) { s.setOrder({ discount_price: Math.max(0, Number(v) || 0) }) },
                      }">
                      <x-ui.keypad-field model="orderDiscount" :label="__('Discount')" money data-test="offline-discount" />
                      <span x-show="s.issues.discount_price" class="mt-1 block text-xs text-pos-danger">{{ __('The discount cannot be more than the subtotal.') }}</span>
                    </div>
                  </template>
                  <label class="block">
                    <span class="mb-2 block text-sm font-medium">{{ __('Note') }}</span>
                    <textarea rows="2" maxlength="255" class="w-full border border-pos-input-border bg-pos-surface px-3 py-2 text-sm focus:border-pos-primary focus:ring-0"
                      :value="s.cart.order.note" @change="s.setOrder({ note: $event.target.value })"></textarea>
                  </label>
                </div>

                <dl x-show="s.cart.lines.length > 0" class="space-y-1 border border-pos-border bg-pos-surface p-3 text-sm" data-test="offline-totals">
                  <div class="flex justify-between"><dt class="text-pos-muted">{{ __('Subtotal') }}</dt><dd class="pos-num" x-text="money(s.totals.subtotal)"></dd></div>
                  <div x-show="s.totals.total_discount_per_item > 0" class="flex justify-between"><dt class="text-pos-muted">{{ __('Item discounts') }}</dt><dd class="pos-num" x-text="'−' + money(s.totals.total_discount_per_item)"></dd></div>
                  <div x-show="s.totals.discount_price > 0" class="flex justify-between"><dt class="text-pos-muted">{{ __('Discount') }}</dt><dd class="pos-num" x-text="'−' + money(s.totals.discount_price)"></dd></div>
                  <div x-show="s.totals.tax_price > 0" class="flex justify-between"><dt class="text-pos-muted" x-text="@js(__('Tax')) + ' ' + qty(s.totals.tax) + '%'"></dt><dd class="pos-num" x-text="money(s.totals.tax_price)"></dd></div>
                  <div class="flex justify-between text-base font-bold"><dt>{{ __('Total') }}</dt><dd class="pos-num" x-text="money(s.totals.amount_due)" data-test="offline-amount-due"></dd></div>
                </dl>
                <p x-show="Object.keys(s.issues).some(k => k.startsWith('lines.'))" class="text-sm text-pos-danger">{{ __('The discount cannot be more than the line price.') }}</p>

                <div class="flex gap-2" x-show="s.cart.lines.length > 0">
                  <x-ui.button variant="ghost" class="text-pos-danger" icon="heroicon-m-trash"
                    @click="confirm({{ \Illuminate\Support\Js::from(__('Clear the cart?')) }}) && s.clearCart()">{{ __('Clear') }}</x-ui.button>
                  <x-ui.button class="flex-1" size="lg" @click="goPay()" data-test="offline-checkout">
                    <span class="flex-1 text-left">{{ __('Pay') }}</span>
                    <span class="pos-num" x-text="money(s.totals.amount_due)"></span>
                  </x-ui.button>
                </div>
              </div>
            </template>

            <template x-if="!outboxOpen && s.canSell && view === 'pay'">
              <div class="space-y-4 p-4" data-test="offline-pay">
                <div class="text-center">
                  <p class="text-sm text-pos-muted">{{ __('Total payment') }}</p>
                  <p class="pos-num text-3xl font-bold" x-text="money(due)"></p>
                </div>
                <div class="grid grid-cols-2 gap-2">
                  <template x-for="m in offlineMethods" :key="m.id">
                    <button type="button" @click="m.offline && (methodId = m.id)" x-bind:disabled="!m.offline"
                      class="flex flex-col items-start border p-3 text-left text-sm disabled:opacity-50"
                      :class="Number(methodId) === Number(m.id) ? 'border-pos-primary bg-pos-primary-soft' : 'border-pos-border bg-pos-surface'"
                      :data-test="'offline-method-' + m.id">
                      <span class="font-semibold" x-text="m.name"></span>
                      <span x-show="!m.offline" class="text-xs text-pos-muted">{{ __('Needs a connection') }}</span>
                    </button>
                  </template>
                </div>
                <template x-if="method && method.type === 'cash'">
                  <div class="space-y-3">
                    <x-ui.keypad-field model="received" :label="__('Cash received')" money data-test="offline-received" />
                    <div class="flex flex-wrap gap-2" x-show="quick.length > 0">
                      <template x-for="amount in quick" :key="amount">
                        <button type="button" class="inline-flex h-9 items-center bg-pos-fill px-3 text-sm font-semibold"
                          @click="received = String(amount)" x-text="money(amount)"></button>
                      </template>
                    </div>
                    <p class="flex justify-between text-sm">
                      <span class="text-pos-muted">{{ __('Total change') }}</span>
                      <span class="pos-num font-semibold" :class="change < 0 ? 'text-pos-danger' : ''" x-text="money(Math.max(0, change))"></span>
                    </p>
                  </div>
                </template>
                <p x-show="error" class="text-sm text-pos-danger" x-text="error"></p>
                <x-ui.button block size="lg" icon="heroicon-m-check" @click="pay()" x-bind:disabled="!canPay" data-test="offline-pay-submit">{{ __('Save sale') }}</x-ui.button>
                <p class="text-center text-xs text-pos-muted">{{ __('The sale is saved on this device and sent when the connection is back.') }}</p>
              </div>
            </template>

            <template x-if="!outboxOpen && view === 'done' && doneSale()">
              <div class="space-y-4 p-4 text-center" data-test="offline-done">
                <x-ui.icon name="heroicon-s-check-badge" class="mx-auto h-16 w-16 text-pos-primary" />
                <h2 class="text-xl font-bold">{{ __('Sale saved') }}</h2>
                <p class="text-pos-muted" x-text="doneSale().local.is_cash ? @js(__('Total change')) : @js(__('Total payment'))"></p>
                <p class="pos-num text-4xl font-bold"
                  x-text="money(doneSale().local.is_cash ? doneSale().local.totals.money_changes : doneSale().local.totals.amount_due)"></p>
                <p class="text-sm" :class="doneSale().status === 'synced' ? 'text-pos-success' : 'text-pos-warning'"
                  x-text="statusLabel(doneSale().status) + ' · ' + (doneSale().result?.selling?.code || doneSale().local.number)" data-test="offline-done-status"></p>
                <div class="flex gap-2">
                  <x-ui.button variant="secondary" class="flex-1" icon="heroicon-m-printer" @click="print(doneSale())" data-test="offline-print">{{ __('Print') }}</x-ui.button>
                  <x-ui.button class="flex-1" @click="newSale()" data-test="offline-new-sale">{{ __('New sale') }}</x-ui.button>
                </div>
              </div>
            </template>
          </div>
        </aside>
        </div>

        <div x-show="!outboxOpen && s.canSell && view === 'catalog' && s.cart.lines.length > 0 && !wide"
          class="border-t border-pos-border bg-pos-surface p-3 pb-safe-bottom">
          <div class="mx-auto max-w-5xl">
            <x-ui.button block size="lg" icon="heroicon-m-shopping-cart" @click="view = 'cart'" data-test="offline-cart-bar">
              <span class="flex-1 text-left" x-text="qty(s.count) + ' × '"></span>
              <span class="pos-num" x-text="money(s.totals.amount_due)"></span>
            </x-ui.button>
          </div>
        </div>

        <div x-show="detail" x-cloak class="fixed inset-0 z-50 flex items-end justify-center bg-black/40" @click.self="detail = null">
          <template x-if="detail">
            <div class="w-full max-w-lg space-y-4 bg-pos-surface p-4 pb-safe-bottom" data-test="offline-detail">
              <div>
                <h3 class="text-lg font-bold" x-text="detail.product.name"></h3>
                <p class="pos-num text-lg font-semibold text-pos-primary" x-text="money(detailPrice())"></p>
                <p x-show="detail.product.tracks_stock && s.settings.features.show_stock" class="text-sm text-pos-muted"
                  x-text="stockLabel(detail.product) + ' ' + (detail.product.unit || '')"></p>
              </div>
              <div>
                <span class="mb-2 block text-sm font-medium">{{ __('Quantity') }}</span>
                <div class="flex items-start gap-2">
                  <button type="button" class="flex h-11 w-11 items-center justify-center border border-pos-border" @click="detail.qty = Math.max(1, Number(detail.qty) - 1)">
                    <x-ui.icon name="heroicon-m-minus" class="h-4 w-4" />
                  </button>
                  <x-ui.keypad-field model="detail.qty" :min="1" class="flex-1" />
                  <button type="button" class="flex h-11 w-11 items-center justify-center border border-pos-border" @click="detail.qty = Number(detail.qty) + 1">
                    <x-ui.icon name="heroicon-m-plus" class="h-4 w-4" />
                  </button>
                </div>
              </div>
              <template x-if="(detail.product.price_units || []).length > 0">
                <label class="block">
                  <span class="mb-2 block text-sm font-medium">{{ __('Other price') }}</span>
                  <select x-model="detail.price_unit_id" class="h-11 w-full border border-pos-input-border bg-pos-surface px-3 text-sm focus:border-pos-primary focus:ring-0">
                    <option value="" x-text="(detail.product.unit || @js(__('Base unit'))) + ' · ' + money(detail.product.selling_price)"></option>
                    <template x-for="unit in detail.product.price_units" :key="unit.id">
                      <option :value="String(unit.id)" x-text="unit.unit + ' · ' + money(unit.selling_price)" :selected="String(detail.price_unit_id) === String(unit.id)"></option>
                    </template>
                  </select>
                </label>
              </template>
              <label class="block">
                <span class="mb-2 block text-sm font-medium">{{ __('Note') }}</span>
                <textarea rows="2" maxlength="255" x-model="detail.note" placeholder="{{ __('Add note here (optional)') }}"
                  class="w-full border border-pos-input-border bg-pos-surface px-3 py-2 text-sm focus:border-pos-primary focus:ring-0"></textarea>
              </label>
              <template x-if="s.settings.features.discount">
                <x-ui.keypad-field model="detail.discount" :label="__('Discount')" money />
              </template>
              <div class="flex gap-2">
                <x-ui.button variant="ghost" class="flex-1" @click="detail = null">{{ __('Cancel') }}</x-ui.button>
                <x-ui.button class="flex-1" icon="heroicon-m-shopping-cart" @click="saveDetail()" data-test="offline-detail-save">{{ __('Save') }}</x-ui.button>
              </div>
            </div>
          </template>
        </div>
      </div>
    </div>
  </template>
</div>
