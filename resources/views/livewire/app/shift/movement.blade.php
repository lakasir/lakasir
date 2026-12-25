{{--
  Cash in / out (app.shift.movement), local-first (cash.js, appCash over Alpine.store('appOffline')): the form,
  the till (expected cash, with what this device has not sent yet) and this shift's movements. The same online and
  offline; the service worker keeps the page. The outbox sheet lists queued movements next to the sales.
--}}
<div data-test="pos-cash-movement">
  <x-ui.top-bar :title="__('Cash in / out')" :back="route('app.pos')" />

  <div wire:ignore x-data="appCash(@js($this->cashOptions()))" data-app-pos @app-pos-outbox.window="openSheet('pos-outbox')">
    <x-ui.page>
      <div x-cloak x-show="ready && !hasShift" data-test="pos-cash-no-shift">
        <x-ui.empty-state icon="heroicon-o-information-circle" :title="__('No shift is open.')">
          <x-ui.button variant="secondary" :href="route('app.pos')">{{ __('Back') }}</x-ui.button>
        </x-ui.empty-state>
      </div>

      <form x-show="!ready || hasShift" class="space-y-4" @submit.prevent="save()">
        <x-ui.tabs variant="segmented" model="type"
          :options="collect(\App\Enums\CashMovementType::cases())->mapWithKeys(fn ($case) => [$case->value => $case->label()])->all()" />
        <x-ui.money-input keypad model="amount" :label="__('Amount')" required data-test="pos-cash-movement-amount" />
        <x-ui.input x-model="reason" :label="__('Reason')" maxlength="255" required
          :placeholder="__('e.g. parking, drinking water')" data-test="pos-cash-movement-reason" />

        <x-ui.action-bar>
          <x-ui.button type="submit" block x-bind:disabled="!canSave" data-test="pos-cash-movement-submit">{{ __('Save') }}</x-ui.button>
        </x-ui.action-bar>

        <template x-if="till">
          <x-ui.card :title="__('Cash in the till')" :padding="false" data-test="pos-cash-till">
            <dl class="divide-y divide-pos-border">
              <x-ui.detail :label="__('Starting cash')"><span class="pos-num" x-text="money(till.opening_cash)"></span></x-ui.detail>
              <x-ui.detail :label="__('Cash sales')">
                <span class="pos-num" x-text="money(till.cash_sales)"></span>
                <span x-show="till.unsent.cash_sales > 0" class="block text-xs text-pos-warning"
                  x-text="t('incl. :amount not sent yet', { amount: money(till.unsent.cash_sales) })"></span>
              </x-ui.detail>
              <x-ui.detail :label="__('Cash in')">
                <span class="pos-num" x-text="money(till.cash_in)"></span>
                <span x-show="till.unsent.cash_in > 0" class="block text-xs text-pos-warning"
                  x-text="t('incl. :amount not sent yet', { amount: money(till.unsent.cash_in) })"></span>
              </x-ui.detail>
              <x-ui.detail :label="__('Cash out')">
                <span class="pos-num" x-text="'-' + money(till.cash_out)"></span>
                <span x-show="till.unsent.cash_out > 0" class="block text-xs text-pos-warning"
                  x-text="t('incl. :amount not sent yet', { amount: money(till.unsent.cash_out) })"></span>
              </x-ui.detail>
              <x-ui.detail :label="__('Expected cash')" class="font-semibold">
                <span class="pos-num" x-text="money(till.expected_cash)" data-test="pos-cash-expected"></span>
              </x-ui.detail>
            </dl>
            <p x-show="till.unsent.count > 0" class="border-t border-pos-border px-4 py-3 text-xs text-pos-warning" data-test="pos-cash-till-unsent"
              x-text="t('Includes :count not sent yet from this device', { count: till.unsent.count })"></p>
          </x-ui.card>
        </template>

        <div x-show="movements.length > 0">
          <x-ui.section-header :title="__('This shift')" />
          <x-ui.list inset data-test="pos-cash-movements">
            <template x-for="movement in movements" :key="movement.key">
              <x-ui.list-item bind-title="movement.reason" bind-subtitle="movementSubtitle(movement)"
                bind-meta="(movement.type === 'out' ? '-' : '+') + money(movement.amount)"
                x-bind:data-test="'pos-cash-movement-' + (movement.status || 'stored')">
                <x-slot:leading>
                  <span class="flex h-10 w-10 shrink-0 items-center justify-center bg-pos-fill text-pos-muted">
                    <span x-show="movement.type === 'out'"><x-ui.icon name="heroicon-o-arrow-up-right" class="h-5 w-5" /></span>
                    <span x-show="movement.type !== 'out'"><x-ui.icon name="heroicon-o-arrow-down-left" class="h-5 w-5" /></span>
                  </span>
                </x-slot:leading>
              </x-ui.list-item>
            </template>
          </x-ui.list>
        </div>
      </form>
    </x-ui.page>

    @include('livewire.app.pos.partials.outbox')
  </div>
</div>
