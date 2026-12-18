{{--
  Cart sheets: line-editor, clear-cart, member, table, order-discount, voucher, custom-total, order-note.
  Owner: cart area. The payment area opens `member` by name for credit sales.
  Fields live in Alpine while a sheet is open and go to the server on Save/Apply; each sheet
  reloads its fields from $wire.order when it opens.
--}}
@php
  $order = $this->order;
  $totals = $this->totals;
  $issues = $this->orderIssues();
  $discountOn = feature(\App\Features\Discount::class);
  $memberOn = hasFeatureAndPermission(\App\Features\Member::class, 'read member');
  $voucherOn = hasFeatureAndPermission(\App\Features\Voucher::class);
  $friendOn = can('use friend price');
  $inputClass = 'block w-full border border-pos-input-border bg-pos-surface px-3 h-11 text-sm focus:border-pos-primary focus:ring-0';
  $primaryButton = 'flex h-11 flex-1 items-center justify-center gap-2 bg-pos-primary px-4 font-semibold text-white disabled:opacity-50';
  $secondaryButton = 'flex h-11 flex-1 items-center justify-center border border-pos-border px-4 font-semibold disabled:opacity-50';
@endphp

{{-- Line editor --}}
<div x-data="{
    line: null,
    qty: '',
    discount: '',
    note: '',
    priceUnitId: '',
    unitPrice() {
        if (!this.line) return 0;
        const unit = this.line.units.find(u => String(u.id) === String(this.priceUnitId));
        return unit ? unit.price : this.line.basePrice;
    },
}"
  @pos-line-edit.window="line = $event.detail; qty = String(line.qty); discount = line.discount ? String(line.discount) : ''; note = line.note; priceUnitId = line.priceUnitId ? String(line.priceUnitId) : ''">
  <x-pos.sheet name="line-editor" :title="__('Edit item')">
    <template x-if="line">
      <div class="space-y-4">
        <div>
          <p class="font-semibold" x-text="line.name"></p>
          <p class="text-sm text-pos-muted pos-num" x-text="posMoney(unitPrice())"></p>
        </div>

        <label class="block">
          <span class="mb-1 block text-sm text-pos-muted">{{ __('Qty') }}</span>
          <div class="flex items-center">
            <button type="button" class="flex h-11 w-11 items-center justify-center border border-pos-input-border text-pos-primary"
              @click="qty = String(Math.max(0, (Number(qty) || 0) - 1))" aria-label="{{ __('Decrease') }}">
              <x-filament::icon icon="heroicon-m-minus" class="h-5 w-5" />
            </button>
            <input type="number" inputmode="decimal" min="0" step="any" x-model="qty"
              class="{{ $inputClass }} w-24 flex-none border-x-0 text-center pos-num" data-test="pos-line-editor-qty">
            <button type="button" class="flex h-11 w-11 items-center justify-center border border-pos-input-border text-pos-primary"
              @click="qty = String((Number(qty) || 0) + 1)" aria-label="{{ __('Increase') }}">
              <x-filament::icon icon="heroicon-m-plus" class="h-5 w-5" />
            </button>
          </div>
        </label>

        <template x-if="line.units.length">
          <label class="block">
            <span class="mb-1 block text-sm text-pos-muted">{{ __('Price unit') }}</span>
            <select x-model="priceUnitId" class="{{ $inputClass }}">
              <option value="" x-text="(line.baseUnit || @js(__('Base unit'))) + ' · ' + posMoney(line.basePrice)"></option>
              <template x-for="unit in line.units" :key="unit.id">
                <option :value="String(unit.id)" x-text="unit.unit + ' · ' + posMoney(unit.price)"></option>
              </template>
            </select>
          </label>
        </template>

        @if ($discountOn)
          <label class="block">
            <span class="mb-1 block text-sm text-pos-muted">{{ __('Item discount') }}</span>
            <input type="number" inputmode="decimal" min="0" step="any" x-model="discount" placeholder="0"
              class="{{ $inputClass }} pos-num" data-test="pos-line-editor-discount">
          </label>
        @endif

        <label class="block">
          <span class="mb-1 block text-sm text-pos-muted">{{ __('Note') }}</span>
          <textarea x-model="note" maxlength="255" rows="2"
            class="block w-full border border-pos-input-border bg-pos-surface px-3 py-2 text-sm focus:border-pos-primary focus:ring-0"
            placeholder="{{ __('e.g. less sugar') }}"></textarea>
        </label>
      </div>
    </template>

    <x-slot:footer>
      <div class="flex gap-2">
        <button type="button" class="{{ $secondaryButton }} text-pos-danger" wire:loading.attr="disabled"
          @click="$wire.removeLineAndClose(line.id)" data-test="pos-line-editor-remove">
          {{ __('Remove') }}
        </button>
        <button type="button" class="{{ $primaryButton }}" wire:loading.attr="disabled" wire:target="saveLine"
          @click="$wire.saveLine(line.id, Number(qty) || 0, discount === '' ? 0 : Number(discount), note, priceUnitId === '' ? null : Number(priceUnitId))"
          data-test="pos-line-editor-save">
          <x-filament::loading-indicator class="h-5 w-5" wire:loading wire:target="saveLine" />
          {{ __('Save') }}
        </button>
      </div>
    </x-slot:footer>
  </x-pos.sheet>
</div>

{{-- Clear cart confirm --}}
<x-pos.sheet name="clear-cart" :title="__('Clear cart')">
  <p class="text-sm">{{ __('Remove every item from the cart?') }}</p>
  <x-slot:footer>
    <div class="flex gap-2">
      <button type="button" class="{{ $secondaryButton }}" @click="sheet = null">{{ __('Cancel') }}</button>
      <button type="button" class="{{ $primaryButton }} !bg-pos-danger" wire:click="clearOrder"
        wire:loading.attr="disabled" wire:target="clearOrder" data-test="pos-clear-cart-confirm">
        {{ __('Clear cart') }}
      </button>
    </div>
  </x-slot:footer>
</x-pos.sheet>

{{-- Member --}}
@if ($memberOn)
  <x-pos.sheet name="member" :title="__('Member')">
    <div class="space-y-3">
      <div class="relative">
        <x-filament::icon icon="heroicon-m-magnifying-glass" class="pointer-events-none absolute left-3 top-3 h-5 w-5 text-pos-muted" />
        <input type="search" wire:model.live.debounce.300ms="memberSearch" placeholder="{{ __('Search member') }}"
          class="{{ $inputClass }} pl-10" data-test="pos-member-search">
      </div>

      <div wire:loading.flex wire:target="memberSearch" class="items-center gap-2 text-sm text-pos-muted">
        <x-filament::loading-indicator class="h-4 w-4" /> {{ __('Searching…') }}
      </div>

      <ul class="divide-y divide-pos-border" wire:loading.class="opacity-50" wire:target="memberSearch">
        @forelse ($this->memberResults as $result)
          <li wire:key="pos-member-{{ $result->id }}">
            <button type="button" class="flex w-full items-center gap-3 py-2.5 text-left hover:bg-pos-fill"
              wire:click="selectMember({{ $result->id }})" data-test="pos-member-{{ $result->id }}">
              <span class="min-w-0 flex-1">
                <span class="block truncate font-medium">{{ $result->name }}</span>
                <span class="block truncate text-xs text-pos-muted">{{ collect([$result->code, $result->email])->filter()->join(' · ') }}</span>
              </span>
              @if ((int) $order['member_id'] === $result->id)
                <x-filament::icon icon="heroicon-m-check" class="h-5 w-5 text-pos-primary" />
              @endif
            </button>
          </li>
        @empty
          <li class="py-6 text-center text-sm text-pos-muted">{{ __('No members found') }}</li>
        @endforelse
      </ul>
    </div>
    @if ($order['member_id'])
      <x-slot:footer>
        <button type="button" class="{{ $secondaryButton }} w-full" wire:click="clearMember" @click="sheet = null">
          {{ __('Remove member') }}
        </button>
      </x-slot:footer>
    @endif
  </x-pos.sheet>
@endif

{{-- Table --}}
@if ($this->orderTables->isNotEmpty())
  <x-pos.sheet name="table" :title="__('Table')">
    <div class="grid grid-cols-3 gap-2 sm:grid-cols-4">
      @foreach ($this->orderTables as $table)
        <button type="button" wire:key="pos-table-{{ $table->id }}" wire:click="selectTable({{ $table->id }})"
          @class([
              'h-14 border font-semibold pos-num',
              'border-pos-primary bg-pos-primary text-white' => (int) $order['table_id'] === $table->id,
              'border-pos-border hover:bg-pos-fill' => (int) $order['table_id'] !== $table->id,
          ]) data-test="pos-table-{{ $table->id }}">
          {{ $table->number }}
        </button>
      @endforeach
    </div>
    <x-slot:footer>
      <button type="button" class="{{ $secondaryButton }} w-full" wire:click="selectTable(null)">{{ __('No table') }}</button>
    </x-slot:footer>
  </x-pos.sheet>
@endif

{{-- Order discount --}}
@if ($discountOn)
  <div x-data="{ amount: '' }"
    x-init="$watch('sheet', v => { if (v === 'order-discount') amount = $wire.order.voucher ? '' : (Number($wire.order.discount_price) ? String($wire.order.discount_price) : '') })">
    <x-pos.sheet name="order-discount" :title="__('Discount')">
      <div class="space-y-3">
        <label class="block">
          <span class="mb-1 block text-sm text-pos-muted">{{ __('Discount amount') }}</span>
          <input type="number" inputmode="decimal" min="0" step="any" x-model="amount" placeholder="0"
            class="{{ $inputClass }} pos-num" @keydown.enter.prevent="$wire.applyOrderDiscount(amount)"
            data-test="pos-order-discount-input">
        </label>
        <p class="text-xs text-pos-muted">{{ __('Subtotal') }}: {{ price_format((float) $totals['subtotal']) }}</p>
        @if ($order['voucher'])
          <p class="text-xs text-pos-muted">{{ __('Applying a discount removes the voucher.') }}</p>
        @endif
        @isset($issues['discount_price'])
          <p class="text-xs text-pos-danger">{{ $issues['discount_price'] }}</p>
        @endisset
      </div>
      <x-slot:footer>
        <div class="flex gap-2">
          <button type="button" class="{{ $secondaryButton }}" @click="amount = ''; $wire.applyOrderDiscount(0)">
            {{ __('Clear') }}
          </button>
          <button type="button" class="{{ $primaryButton }}" @click="$wire.applyOrderDiscount(amount)"
            wire:loading.attr="disabled" wire:target="applyOrderDiscount" data-test="pos-order-discount-apply">
            {{ __('Apply') }}
          </button>
        </div>
      </x-slot:footer>
    </x-pos.sheet>
  </div>
@endif

{{-- Voucher --}}
@if ($voucherOn)
  <div x-data="{ code: '', tried: false }"
    x-init="$watch('sheet', v => { if (v === 'voucher') { code = $wire.order.voucher || ''; tried = false } })">
    <x-pos.sheet name="voucher" :title="__('Voucher')">
      <div class="space-y-3">
        @if ($order['voucher'])
          <div class="flex items-center gap-3 border border-pos-border p-3">
            <x-filament::icon icon="heroicon-m-ticket" class="h-5 w-5 text-pos-primary" />
            <div class="min-w-0 flex-1">
              <p class="font-semibold">{{ $order['voucher'] }}</p>
              @isset($issues['voucher'])
                <p class="text-xs text-pos-danger">{{ $issues['voucher'] }}</p>
              @else
                <p class="text-xs text-pos-success pos-num">-{{ price_format((float) $totals['discount_price']) }}</p>
              @endisset
            </div>
            <button type="button" class="text-sm font-semibold text-pos-danger" wire:click="removeVoucher"
              data-test="pos-voucher-remove">{{ __('Remove') }}</button>
          </div>
        @endif

        <label class="block">
          <span class="mb-1 block text-sm text-pos-muted">{{ __('Voucher code') }}</span>
          <input type="text" x-model="code" autocapitalize="characters" autocomplete="off"
            class="{{ $inputClass }} uppercase" @keydown.enter.prevent="tried = true; $wire.applyVoucher(code)"
            data-test="pos-voucher-code">
        </label>
        @if ($orderVoucherError)
          <p class="text-sm text-pos-danger" x-show="tried" data-test="pos-voucher-error">{{ $orderVoucherError }}</p>
        @endif
        @if ((float) $order['discount_price'] > 0 && ! $order['voucher'])
          <p class="text-xs text-pos-muted">{{ __('A voucher replaces the manual discount.') }}</p>
        @endif

        @php
          $vouchers = $this->availableVouchers->reject(fn ($v) => $v->code === $order['voucher']);
        @endphp
        @if ($vouchers->isNotEmpty())
          <div class="pt-2" data-test="pos-voucher-available">
            <p class="mb-2 text-sm text-pos-muted">{{ __('Available vouchers') }}</p>
            <div class="space-y-2">
              @foreach ($vouchers as $voucher)
                <button type="button" wire:key="pos-voucher-{{ $voucher->id }}"
                  class="flex w-full items-center gap-3 border border-pos-border px-3 py-2 text-left hover:bg-pos-fill"
                  @click="code = @js($voucher->code); tried = true; $wire.applyVoucher(@js($voucher->code))">
                  <x-filament::icon icon="heroicon-m-ticket" class="h-5 w-5 text-pos-primary" />
                  <span class="min-w-0 flex-1">
                    <span class="block font-semibold">{{ $voucher->code }}</span>
                    <span class="block truncate text-xs text-pos-muted">{{ $voucher->name }}</span>
                  </span>
                  <span class="text-sm font-semibold text-pos-primary pos-num">
                    {{ $voucher->type === 'percentage' ? rtrim(rtrim(number_format((float) $voucher->nominal, 2, '.', ''), '0'), '.').'%' : price_format((float) $voucher->nominal) }}
                  </span>
                </button>
              @endforeach
            </div>
          </div>
        @endif
      </div>
      <x-slot:footer>
        <button type="button" class="{{ $primaryButton }} w-full" @click="tried = true; $wire.applyVoucher(code)" :disabled="!code.trim()"
          wire:loading.attr="disabled" wire:target="applyVoucher" data-test="pos-voucher-apply">
          <x-filament::loading-indicator class="h-5 w-5" wire:loading wire:target="applyVoucher" />
          {{ __('Apply') }}
        </button>
      </x-slot:footer>
    </x-pos.sheet>
  </div>
@endif

{{-- Custom total (friend price) --}}
@if ($friendOn)
  <div x-data="{ amount: '', reason: '' }"
    x-init="$watch('sheet', v => { if (v === 'custom-total') { amount = $wire.order.friend_price ? String($wire.order.custom_total ?? '') : ''; reason = $wire.order.friend_reason || '' } })">
    <x-pos.sheet name="custom-total" :title="__('Custom total')">
      <div class="space-y-3">
        <p class="text-sm text-pos-muted">
          {{ __('Normal total') }}: <span class="font-semibold text-pos-text pos-num">{{ price_format((float) $totals['normal_amount_due']) }}</span>
        </p>
        <label class="block">
          <span class="mb-1 block text-sm text-pos-muted">{{ __('Amount to charge') }}</span>
          <input type="number" inputmode="decimal" min="0" step="any" x-model="amount" placeholder="0"
            class="{{ $inputClass }} pos-num" data-test="pos-custom-total-amount">
        </label>
        @error('custom_total')
          <p class="text-xs text-pos-danger" data-test="pos-custom-total-error">{{ $message }}</p>
        @enderror
        <label class="block">
          <span class="mb-1 block text-sm text-pos-muted">{{ __('Reason') }}</span>
          <input type="text" x-model="reason" maxlength="255" class="{{ $inputClass }}"
            placeholder="{{ __('e.g. regular customer') }}" data-test="pos-custom-total-reason">
        </label>
        @error('friend_reason')
          <p class="text-xs text-pos-danger">{{ $message }}</p>
        @enderror
      </div>
      <x-slot:footer>
        <div class="flex gap-2">
          @if ($order['friend_price'])
            <button type="button" class="{{ $secondaryButton }}" wire:click="clearCustomTotal">{{ __('Clear') }}</button>
          @endif
          <button type="button" class="{{ $primaryButton }}" @click="$wire.applyCustomTotal(amount, reason)"
            wire:loading.attr="disabled" wire:target="applyCustomTotal" data-test="pos-custom-total-apply">
            {{ __('Apply') }}
          </button>
        </div>
      </x-slot:footer>
    </x-pos.sheet>
  </div>
@endif

{{-- Sales channel --}}
<div x-data="{
    pick(channel) { $wire.selectChannel(channel); },
}">
  <x-pos.sheet name="channel" :title="__('Sales channel')">
    <div class="grid grid-cols-2 gap-2">
      @foreach (\App\Enums\SalesChannel::cases() as $case)
        <button type="button" wire:key="pos-channel-{{ $case->value }}" @click="pick('{{ $case->value }}')"
          @class([
              'h-14 border px-3 text-left text-sm font-semibold',
              'border-pos-primary bg-pos-primary text-white' => $order['channel'] === $case->value,
              'border-pos-border hover:bg-pos-fill' => $order['channel'] !== $case->value,
          ]) data-test="pos-channel-{{ $case->value }}">
          {{ $case->label() }}
        </button>
      @endforeach
    </div>
  </x-pos.sheet>
</div>

{{-- Platform fee (delivery channels only) --}}
@if ($this->channel->isDelivery())
  <div x-data="{ amount: '', fixed: '', preview: 0 }"
    x-init="$watch('sheet', v => { if (v === 'fee') { amount = Number($wire.order.fee_percent) ? String($wire.order.fee_percent) : ''; fixed = Number($wire.order.fee_fixed) ? String($wire.order.fee_fixed) : ''; $wire.feePreview(amount, fixed).then(v => preview = v) } })">
    <x-pos.sheet name="fee" :title="__('Platform fee')">
      <div class="space-y-3">
        <label class="block">
          <span class="mb-1 block text-sm text-pos-muted">{{ __(':channel fee (%)', ['channel' => $this->channel->label()]) }}</span>
          <input type="number" inputmode="decimal" min="0" max="100" step="any" x-model="amount" placeholder="0"
            class="{{ $inputClass }} pos-num" @keydown.enter.prevent="$wire.applyFeePercent(amount, fixed)" data-test="pos-fee-input">
        </label>
        <label class="block">
          <span class="mb-1 block text-sm text-pos-muted">{{ __('Fixed fee per order') }}</span>
          <input type="number" inputmode="decimal" min="0" step="any" x-model="fixed" placeholder="0"
            class="{{ $inputClass }} pos-num" @keydown.enter.prevent="$wire.applyFeePercent(amount, fixed)" data-test="pos-fee-fixed-input">
        </label>
        <p class="text-sm text-pos-muted">
          {{ __('Platform fee') }}: <span class="pos-num font-medium" x-text="posMoney(preview)" data-test="pos-fee-preview"></span>
        </p>
        <p class="text-xs text-pos-muted">
          {{ __('The customer pays the total; the fee is subtracted in the report.') }}
        </p>
      </div>
      <x-slot:footer>
        <button type="button" class="{{ $primaryButton }}" @click="$wire.applyFeePercent(amount, fixed)"
          wire:loading.attr="disabled" wire:target="applyFeePercent" data-test="pos-fee-apply">
          {{ __('Apply') }}
        </button>
      </x-slot:footer>
    </x-pos.sheet>
  </div>
@endif

{{-- Order note --}}
<div x-data="{ note: '' }" x-init="$watch('sheet', v => { if (v === 'order-note') note = $wire.order.note || '' })">
  <x-pos.sheet name="order-note" :title="__('Order note')">
    <textarea x-model="note" maxlength="255" rows="4"
      class="block w-full border border-pos-input-border bg-pos-surface px-3 py-2 text-sm focus:border-pos-primary focus:ring-0"
      placeholder="{{ __('A note for this order') }}" data-test="pos-order-note"></textarea>
    <p class="mt-1 text-right text-xs text-pos-muted pos-num" x-text="note.length + ' / 255'"></p>
    <x-slot:footer>
      <button type="button" class="{{ $primaryButton }} w-full" @click="$wire.saveOrderNote(note)"
        wire:loading.attr="disabled" wire:target="saveOrderNote">
        {{ __('Save') }}
      </button>
    </x-slot:footer>
  </x-pos.sheet>
</div>
