{{--
  The cart, rendered by Alpine from the local cart (pos.js, appPos): lines, order rows, totals, Pay.
  $pane: the catalog's right pane from 840px (inline header, docked action bar); otherwise the phone page app.pos.cart.
  Sheets: partials.cart-sheets (line, member, table, discount, voucher, custom-total, note, clear-cart).
--}}
@php
  $pane = $pane ?? false;
@endphp
<div data-test="pos-cart" @class(['flex h-full min-h-0 flex-col' => $pane])>
  @if ($pane)
    <x-ui.top-bar inline :title="__('Cart')" bind-title="t('Cart') + (ready && s.cart.lines.length > 0 ? ' (' + qty(count) + ')' : '')">
      <x-slot:actions>
        <x-ui.icon-button icon="heroicon-m-trash" variant="danger" :label="__('Clear cart')" @click="sheet = 'clear-cart'"
          x-show="ready && s.cart.lines.length > 0" x-cloak data-test="pos-clear-cart" />
      </x-slot:actions>
    </x-ui.top-bar>
  @else
    <x-ui.top-bar :title="__('Cart')" :back="route('app.pos')">
      <x-slot:actions>
        <x-ui.icon-button icon="heroicon-m-trash" variant="danger" :label="__('Clear cart')" @click="sheet = 'clear-cart'"
          x-show="$store.appOffline?.ready && $store.appOffline.cart.lines.length > 0" x-cloak data-test="pos-clear-cart" />
      </x-slot:actions>
    </x-ui.top-bar>
  @endif

  @unless ($pane)
    @include('livewire.app.pos.partials.offline-notice')
  @endunless

  <div x-show="!ready" @class(['flex-1' => $pane])><x-ui.skeleton variant="list" :count="3" /></div>

  <div x-cloak x-show="ready && s.cart.lines.length === 0" @class(['flex flex-1 flex-col justify-center' => $pane])>
    <x-ui.page>
      <x-ui.empty-state icon="heroicon-o-shopping-cart" :title="__('The cart is empty')"
        :description="$pane ? __('Tap a product to add it.') : null" data-test="pos-cart-empty">
        @unless ($pane)
          <x-ui.button :href="route('app.pos')">{{ __('Add products') }}</x-ui.button>
        @endunless
      </x-ui.empty-state>
    </x-ui.page>
  </div>

  <div x-cloak x-show="ready && s.cart.lines.length > 0" @class(['flex min-h-0 flex-1 flex-col' => $pane])>
    <div @class(['min-h-0 flex-1 overflow-y-auto' => $pane]) data-test="pos-cart-body">
      <x-ui.page>
        <x-ui.card :padding="false">
          <x-ui.list>
            <template x-for="(line, index) in (ready ? s.cart.lines : [])" :key="line.key">
              <x-ui.list-item bind-title="lineName(line)" bind-subtitle="lineSubtitle(line, index)" bind-meta="money(lineTotal(index))"
                @click="openLine(line)" x-bind:data-test="'pos-line-' + line.product_id">
                <x-slot:leading>
                  <x-ui.avatar bind-src="lineProduct(line)?.image" bind-name="lineName(line)" />
                </x-slot:leading>
                <span x-show="Number(line.discount_price) > 0" class="block text-xs text-pos-success"
                  x-text="t('Discount') + ' -' + money(line.discount_price)"></span>
                <span x-show="line.note" class="block truncate text-xs text-pos-muted" x-text="'* ' + line.note"></span>
                <span x-show="lineIssue(index)" class="block text-xs text-pos-danger">{{ __('The discount cannot be more than the line price.') }}</span>
                <x-slot:below class="flex items-center justify-end gap-2 px-4 pb-3">
                  <x-ui.icon-button icon="heroicon-m-minus" variant="secondary" size="sm" :label="__('Decrease')"
                    @click="bump(line, -1)" x-bind:data-test="'pos-line-dec-' + line.product_id" />
                  <span class="pos-num w-10 text-center text-sm font-semibold" x-text="qty(line.qty)"></span>
                  <x-ui.icon-button icon="heroicon-m-plus" variant="secondary" size="sm" :label="__('Increase')"
                    @click="bump(line, 1)" x-bind:data-test="'pos-line-inc-' + line.product_id" />
                </x-slot:below>
              </x-ui.list-item>
            </template>
          </x-ui.list>
        </x-ui.card>

        <x-ui.card :padding="false">
          <x-ui.list>
            @if ($this->membersEnabled())
              <x-ui.list-item icon="heroicon-o-user" :title="__('Member')" bind-subtitle="memberName(order.member_id) || t('No member')"
                @click="sheet = 'member'" chevron data-test="pos-row-member" />
            @endif
            <template x-if="ready && s.tables.length > 0">
              <x-ui.list-item icon="heroicon-o-squares-2x2" :title="__('Table')" bind-subtitle="tableName(order.table_id) || t('No table')"
                @click="sheet = 'table'" chevron data-test="pos-row-table" />
            </template>
            @if ($this->discountEnabled())
              <x-ui.list-item icon="heroicon-o-receipt-percent" :title="__('Discount')"
                bind-subtitle="!order.voucher && Number(order.discount_price) > 0 ? '-' + money(order.discount_price) : t('Add discount')"
                @click="openDiscount()" chevron data-test="pos-row-discount">
                <span x-show="issues.discount_price" class="block text-xs text-pos-danger" data-test="pos-issue-discount">{{ __('The discount cannot be more than the subtotal.') }}</span>
              </x-ui.list-item>
            @endif
            @if ($this->voucherEnabled())
              <x-ui.list-item icon="heroicon-o-ticket" :title="__('Voucher')" bind-title="order.voucher ? t('Voucher') + ' (' + order.voucher.code + ')' : t('Voucher')"
                bind-subtitle="!online && !order.voucher ? t('Needs a connection') : (!order.voucher ? t('Add voucher') : (issues.voucher ? t('Not applied') : '-' + money(orderDiscount)))"
                @click="openVoucher()" x-bind:class="!online && 'opacity-60'" chevron data-test="pos-row-voucher">
                <span x-show="issues.voucher" class="block text-xs text-pos-danger" data-test="pos-issue-voucher">{{ __('The voucher no longer applies.') }}</span>
              </x-ui.list-item>
            @endif
            @if ($this->allows('use friend price'))
              <x-ui.list-item icon="heroicon-o-hand-raised" :title="__('Custom total')"
                bind-subtitle="order.friend ? money(order.friend.total) : (online ? t('Set') : t('Needs a connection'))"
                @click="openCustomTotal()" x-bind:class="!online && 'opacity-60'" chevron data-test="pos-row-custom-total">
                <span x-show="issues.custom_total" class="block text-xs text-pos-danger" data-test="pos-issue-custom-total"
                  x-text="issues.custom_total === 'custom_total_zero' ? t('The custom total must be more than 0.') : t('A friend price cannot be more than the normal total.')"></span>
              </x-ui.list-item>
            @endif
            <x-ui.list-item icon="heroicon-o-truck" :title="__('Sales channel')" bind-subtitle="t('channel.' + channel)" data-test="pos-row-channel">
              <span x-show="channel !== 'direct'" class="block text-xs text-pos-muted"
                x-text="t('Platform fee') + ': ' + (Number(totals.fee_percent) > 0 || Number(totals.fee) > 0 ? rate(totals.fee_percent) + '% · -' + money(totals.fee) : t('Not set'))"></span>
            </x-ui.list-item>
            <x-ui.list-item icon="heroicon-o-pencil-square" :title="__('Order note')" bind-subtitle="order.note || t('Add note')"
              @click="openNote()" chevron data-test="pos-row-note" />
          </x-ui.list>
        </x-ui.card>

        <x-ui.card>
          <dl class="space-y-1.5 text-sm" data-test="pos-summary">
            <div class="flex justify-between gap-3">
              <dt class="text-pos-muted">{{ __('Subtotal') }}</dt>
              <dd class="pos-num" data-test="pos-summary-subtotal" x-text="money(totals.subtotal)"></dd>
            </div>
            <div class="flex justify-between gap-3" x-show="Number(totals.total_discount_per_item) > 0">
              <dt class="text-pos-muted">{{ __('Item discounts') }}</dt>
              <dd class="pos-num" x-text="'-' + money(totals.total_discount_per_item)"></dd>
            </div>
            <div class="flex justify-between gap-3" x-show="orderDiscount > 0">
              <dt class="text-pos-muted" x-text="totals.voucher_applied ? t('Voucher') + ' ' + (order.voucher?.code || '') : t('Discount')"></dt>
              <dd class="pos-num" data-test="pos-summary-discount" x-text="'-' + money(orderDiscount)"></dd>
            </div>
            @if ($this->taxEnabled())
              <div class="flex justify-between gap-3" x-show="Number(totals.tax_price) > 0">
                <dt class="text-pos-muted" x-text="t('Tax') + ' ' + rate(totals.tax) + '%'"></dt>
                <dd class="pos-num" data-test="pos-summary-tax" x-text="money(totals.tax_price)"></dd>
              </div>
            @endif
            <div class="flex justify-between gap-3" x-show="totals.friend_price">
              <dt class="min-w-0 text-pos-muted">
                {{ __('Friend price') }}
                <span class="block truncate text-xs" x-text="order.friend?.reason || ''"></span>
              </dt>
              <dd class="pos-num text-right">
                <span class="block text-xs text-pos-muted line-through" x-text="money(totals.normal_amount_due)"></span>
                <span x-text="money(totals.amount_due)"></span>
              </dd>
            </div>
            <div class="flex items-baseline justify-between gap-3 border-t border-pos-border pt-2">
              <dt class="text-base font-semibold">{{ __('Total') }}</dt>
              <dd class="pos-num text-xl font-bold" data-test="pos-summary-total" x-text="money(totals.amount_due)"></dd>
            </div>
            <div class="flex justify-between gap-3" x-show="channel !== 'direct' && Number(totals.fee) > 0">
              <dt class="text-pos-muted">{{ __('Net received') }}</dt>
              <dd class="pos-num font-semibold" x-text="money(totals.amount_due - totals.fee)"></dd>
            </div>
          </dl>
        </x-ui.card>
      </x-ui.page>
    </div>

    <x-ui.action-bar :docked="$pane">
      <x-ui.button block size="lg" @click="checkout()" data-test="pos-pay">
        {{ __('Pay') }} · <span class="pos-num" x-text="money(totals.amount_due)"></span>
      </x-ui.button>
    </x-ui.action-bar>
  </div>
</div>
