{{--
  Payment, rendered by Alpine from the local cart (pos.js, appPos): sales channel, methods, cash with keypad and quick
  amounts, QRIS (the shop's static image, kept by the service worker for offline), other methods, credit. Steps: choose → success | rejected (the server total differs, nothing stored).
  Online the sale is stored by app.pos.checkout; offline it is queued (credit needs the server and is disabled).
  $pane: the catalog's payment modal from 840px (× closes it); otherwise the phone page app.pos.payment.
--}}
@php
  $pane = $pane ?? false;
  $shopName = app(\App\Services\MobileApp\Pos\PosReceipts::class)->shopName();
  $icons = ['cash' => 'heroicon-m-banknotes', 'qr' => 'heroicon-m-qr-code', 'other' => 'heroicon-m-credit-card', 'credit' => 'heroicon-m-calendar-days'];
@endphp
<div data-test="pos-payment" @class(['flex h-full min-h-0 flex-col' => $pane])>
  @if ($pane)
    <x-ui.top-bar inline :title="__('Payment')"
      bind-title="payStep === 'rejected' ? (rejection?.total_changed ? t('The total changed') : t('The sale was not accepted')) : t('Payment')"
      close-action="closeModal()" />
  @else
    <x-ui.top-bar :title="__('Payment')" :back="route('app.pos.cart')" />
    @include('livewire.app.pos.partials.offline-notice')
  @endif

  <div x-cloak x-show="sending" class="fixed inset-0 z-40 flex flex-col items-center justify-center gap-4 bg-pos-surface/95"
    data-test="payment-wait">
    <x-ui.spinner class="h-10 w-10 text-pos-primary" />
    <p class="text-lg text-pos-muted">{{ __('Please wait') }}</p>
  </div>

  <div @class(['min-h-0 flex-1 overflow-y-auto' => $pane]) data-test="pos-payment-body">
    <div x-show="!ready || !started"><x-ui.skeleton variant="list" :count="3" /></div>

    <x-ui.page x-cloak x-show="ready && started">
      <template x-if="payStep === 'rejected'">
        <x-ui.card data-test="payment-rejected">
          <ul class="space-y-1 text-sm text-pos-danger" data-test="payment-rejected-messages">
            <template x-for="message in (rejection?.messages || [])"><li x-text="message"></li></template>
          </ul>
          <p class="mt-2 text-sm text-pos-muted">{{ __('Nothing was charged. Go back to the cart, check it, and pay again.') }}</p>
          <table class="mt-3 w-full text-sm" x-show="rejection?.server">
            <thead>
              <tr class="text-pos-muted">
                <th></th>
                <th class="py-1 text-right font-normal">{{ __('You saw') }}</th>
                <th class="py-1 text-right font-normal">{{ __('On the server') }}</th>
              </tr>
            </thead>
            <tbody>
              <template x-for="(row, i) in rejectionRows()" :key="i">
                <tr :class="row.bold && 'text-base font-bold'">
                  <td class="py-1.5" :class="!row.bold && 'text-pos-muted'" x-text="row.label"></td>
                  <td class="pos-num py-1.5 text-right" x-text="money(row.saw)"></td>
                  <td class="pos-num py-1.5 text-right" :class="Math.abs(Number(row.saw || 0) - Number(row.actual || 0)) > 0.009 && 'text-pos-danger'"
                    x-text="money(row.actual)" :data-test="'payment-server-' + i"></td>
                </tr>
              </template>
            </tbody>
          </table>
        </x-ui.card>
      </template>

      <div x-show="payStep === 'choose'" class="space-y-4">
        <x-ui.card :title="__('Sales channel')">
          <x-ui.chip-group>
            @foreach ($this->channels() as $case)
              <x-ui.chip bind-active="channel === '{{ $case->value }}'" @click="selectChannel('{{ $case->value }}')"
                data-test="payment-channel-{{ $case->value }}">{{ $case->label() }}</x-ui.chip>
            @endforeach
          </x-ui.chip-group>
          <dl x-show="channel !== 'direct'" class="mt-3 space-y-1 text-sm" data-test="payment-fee">
            <div class="flex justify-between gap-3">
              <dt class="text-pos-muted">{{ __('Gross') }}</dt>
              <dd class="pos-num" x-text="money(due)"></dd>
            </div>
            <div class="flex justify-between gap-3">
              <dt class="text-pos-muted" x-text="t('Platform fee') + ' ' + rate(totals.fee_percent) + '%'"></dt>
              <dd class="pos-num" data-test="payment-fee-amount" x-text="'-' + money(totals.fee)"></dd>
            </div>
            <div class="flex justify-between gap-3 border-t border-pos-border pt-1 font-semibold">
              <dt>{{ __('Net received') }}</dt>
              <dd class="pos-num" x-text="money(due - totals.fee)"></dd>
            </div>
          </dl>
        </x-ui.card>

        <div class="flex items-baseline justify-between gap-3 border-b border-pos-border pb-3">
          <span class="text-pos-muted">{{ __('Amount due') }}</span>
          <span class="pos-num text-2xl font-bold" data-test="payment-due" x-text="money(due)"></span>
        </div>

        <div x-show="methods.length === 0">
          <x-ui.empty-state icon="heroicon-o-information-circle" :title="__('No payment methods. Add one in the admin panel.')"
            data-test="payment-no-methods" />
        </div>

        <div x-show="methods.length > 0" class="space-y-4">
          <div class="grid grid-cols-2 gap-2 pos:grid-cols-3" role="radiogroup" aria-label="{{ __('Payment method') }}">
            <template x-for="m in methods" :key="m.id">
              <button type="button" role="radio" :aria-checked="Number(methodId) === Number(m.id)" :data-test="'payment-method-' + m.id"
                :disabled="!methodEnabled(m)"
                class="flex items-center gap-2 border bg-pos-surface px-3 py-3 text-left text-sm font-semibold disabled:opacity-50"
                :class="Number(methodId) === Number(m.id) ? 'border-pos-primary text-pos-primary' : 'border-pos-border'"
                @click="selectMethod(m)">
                @foreach ($icons as $kind => $icon)
                  <span x-show="kindOf(m) === '{{ $kind }}'" class="inline-flex"><x-ui.icon :name="$icon" class="h-5 w-5 shrink-0" /></span>
                @endforeach
                <span class="min-w-0 flex-1">
                  <span class="block truncate" x-text="m.name"></span>
                  <span x-show="!methodEnabled(m)" class="block text-xs font-normal text-pos-muted">{{ __('Needs a connection') }}</span>
                </span>
                <x-ui.badge x-show="m.is_credit">{{ __('Credit') }}</x-ui.badge>
              </button>
            </template>
          </div>

          <x-ui.card x-cloak x-show="kind === 'cash'" data-test="payment-cash">
            <div class="space-y-3">
              <div class="flex items-center gap-3 border border-pos-border bg-pos-fill px-4 py-3">
                <span class="text-pos-muted">{{ __('Cash received') }}</span>
                <span class="pos-num flex-1 text-right text-2xl" :class="paid === '' ? 'text-pos-muted' : ''"
                  x-text="money(paidAmount)" data-test="payment-paid"></span>
              </div>
              <div class="flex items-center justify-between" data-test="payment-change">
                <span :class="enough ? 'text-pos-muted' : 'text-pos-danger'" x-text="enough ? t('Change') : t('Not enough')"></span>
                <span class="pos-num text-lg font-bold" :class="enough ? 'text-pos-success' : 'text-pos-danger'"
                  x-text="money(enough ? paidAmount - due : due - paidAmount)"></span>
              </div>
              <div x-show="quick.length > 0">
                <p class="mb-2 text-sm text-pos-muted">{{ __('Quick amount') }}</p>
                <div class="grid grid-cols-3 gap-2" data-test="payment-quick">
                  <template x-for="amount in quick" :key="amount">
                    <x-ui.chip class="pos-num justify-center" bind-active="paidAmount === amount" @click="setAmount(amount)"
                      x-bind:data-test="'payment-quick-' + amount"><span x-text="money(amount)"></span></x-ui.chip>
                  </template>
                </div>
              </div>
              <x-ui.keypad model="paid" x-on:app-keypad-enter="submit()" />
            </div>
          </x-ui.card>

          <x-ui.card x-cloak x-show="kind === 'qr'" data-test="payment-qr">
            <div class="flex flex-col items-center gap-3 text-center">
              <p class="text-lg font-semibold">{{ $shopName }}</p>
              <template x-if="kind === 'qr' && current.qris_image_url">
                <div class="relative flex aspect-square w-full max-w-[280px] items-center justify-center">
                  <div x-show="img === 'loading'" class="absolute inset-0 flex items-center justify-center">
                    <x-ui.spinner class="h-8 w-8 text-pos-primary" />
                  </div>
                  <img :src="current.qris_image_url" alt="QRIS" class="h-full w-full object-contain" x-show="img === 'loaded'"
                    x-init="if ($el.complete && $el.naturalWidth) img = 'loaded'" @load="img = 'loaded'" x-on:error="img = 'failed'"
                    data-test="payment-qris-image" />
                  <p x-show="img === 'failed'" class="text-pos-muted">{{ __('The QRIS image could not be loaded.') }}</p>
                </div>
              </template>
              <template x-if="kind === 'qr' && !current.qris_image_url">
                <p class="py-4 text-pos-muted" data-test="payment-qris-missing">{{ __('No QRIS image set for this method') }}</p>
              </template>
              <p class="text-pos-muted">{{ __('Scan this QR code') }}</p>
              <p class="text-sm text-pos-muted">{{ __('Check that the payment arrived, then tap Payment received.') }}</p>
            </div>
          </x-ui.card>

          <x-ui.card x-cloak x-show="kind === 'other'" data-test="payment-other">
            <p class="text-center text-pos-muted"
              x-text="@js(__('Confirm the customer has paid with :method.', ['method' => '__METHOD__'])).replace('__METHOD__', current?.name ?? '')"></p>
          </x-ui.card>

          <x-ui.card x-cloak x-show="kind === 'credit'" data-test="payment-credit">
            <div class="space-y-3">
              <template x-if="order.member_id">
                <x-ui.list>
                  <x-ui.list-item icon="heroicon-o-user" bind-title="memberName(order.member_id) || ''" :subtitle="__('Member')" @click="sheet = 'member'" chevron />
                </x-ui.list>
              </template>
              <template x-if="!order.member_id">
                <div class="space-y-2 border border-pos-danger px-4 py-3" data-test="payment-credit-no-member">
                  <p class="text-pos-danger">{{ __('Choose a member first') }}</p>
                  <p class="text-sm text-pos-muted">{{ __('A credit sale is owed by a member.') }}</p>
                  @if ($this->membersEnabled())
                    <x-ui.button variant="secondary" size="sm" @click="sheet = 'member'">{{ __('Choose member') }}</x-ui.button>
                  @endif
                </div>
              </template>
              <x-ui.date-input x-model="dueDate" :label="__('Due date')" min="{{ now()->toDateString() }}" data-test="payment-due-date" />
              <p class="text-sm text-pos-muted">{{ __('Nothing is paid now; the total is recorded as a receivable.') }}</p>
            </div>
          </x-ui.card>

          <p x-show="!online" class="text-center text-xs text-pos-muted">{{ __('The sale is saved on this device and sent when the connection is back.') }}</p>
        </div>
      </div>
    </x-ui.page>
  </div>

  <div x-cloak x-show="ready && started && payStep === 'rejected'">
    <x-ui.action-bar :docked="$pane">
      <x-ui.button block @click="backToCart()" data-test="payment-back-to-cart">{{ __('Back to cart') }}</x-ui.button>
    </x-ui.action-bar>
  </div>
  <div x-cloak x-show="ready && started && payStep === 'choose' && methods.length > 0">
    <x-ui.action-bar :docked="$pane">
      <x-ui.button block size="lg" x-bind:disabled="!canPay" @click="submit()" data-test="payment-pay">
        <span x-show="kind === 'cash' || !kind">{{ __('Pay') }}</span>
        <span x-cloak x-show="kind === 'qr'">{{ __('Payment received') }}</span>
        <span x-cloak x-show="kind === 'other'">{{ __('Confirm payment') }}</span>
        <span x-cloak x-show="kind === 'credit'">{{ __('Record credit sale') }}</span>
      </x-ui.button>
    </x-ui.action-bar>
  </div>
</div>
