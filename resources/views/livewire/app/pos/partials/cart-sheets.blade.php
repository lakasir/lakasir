{{--
  Sheets of the local-first cart (pos.js, appPos): editing editor, member, table, discount, voucher, custom total,
  order note, clear cart. Number inputs use the keypad. Voucher and custom total are checked on the server
  (ServesLocalCart) and are disabled offline.
--}}
<x-ui.sheet name="line" :title="__('Edit item')">
  <x-slot:heading><span x-text="editing ? editing.product.name : ''">{{ __('Edit item') }}</span></x-slot:heading>
  <template x-if="editing">
    <div class="space-y-4" data-test="pos-line-sheet">
      <x-ui.stepper keypad model="editing.qty" :min="0" bind-max="lineMax()" :label="__('Quantity')" />
      <template x-if="(editing.product.price_units || []).length > 0">
        <x-ui.select x-model="editing.price_unit_id" :label="__('Other price')">
          <option value="" x-text="unitLabel(editing.product)"></option>
          <template x-for="unit in editing.product.price_units" :key="unit.id">
            <option :value="String(unit.id)" x-text="unitLabel(editing.product, unit)" :selected="String(unit.id) === String(editing.price_unit_id)"></option>
          </template>
        </x-ui.select>
      </template>
      @if ($this->discountEnabled())
        <x-ui.money-input keypad model="editing.discount" :label="__('Discount')" />
      @endif
      <x-ui.textarea x-model="editing.note" :label="__('Note')" rows="2" maxlength="255" />
    </div>
  </template>
  <x-slot:footer>
    <div class="flex gap-2">
      <x-ui.button variant="ghost" class="text-pos-danger" icon="heroicon-m-trash" @click="editing && removeLine(editing.key)"
        data-test="pos-line-remove">{{ __('Remove') }}</x-ui.button>
      <x-ui.button class="flex-1" @click="saveLine()" data-test="pos-line-save">{{ __('Save') }}</x-ui.button>
    </div>
  </x-slot:footer>
</x-ui.sheet>

@if ($this->membersEnabled())
  <x-ui.sheet name="member" :title="__('Member')">
    <div class="space-y-3" data-test="pos-member-sheet">
      <x-ui.search-bar x-model="memberSearch" :placeholder="__('Search name, email or code')" />
      <x-ui.list>
        <template x-if="ready && order.member_id">
          <x-ui.list-item icon="heroicon-o-x-mark" :title="__('No member')" @click="selectMember(null)" data-test="pos-member-clear" />
        </template>
        <template x-for="member in (ready ? filteredMembers : [])" :key="member.id">
          <x-ui.list-item bind-title="member.name" bind-subtitle="memberSubtitle(member)" @click="selectMember(member.id)"
            x-bind:data-test="'pos-member-' + member.id">
            <x-slot:leading><x-ui.avatar bind-name="member.name" /></x-slot:leading>
            <x-slot:trailing><x-ui.badge color="primary" x-show="Number(order.member_id) === Number(member.id)">{{ __('Selected') }}</x-ui.badge></x-slot:trailing>
          </x-ui.list-item>
        </template>
        <li x-show="ready && filteredMembers.length === 0" class="px-4 py-6 text-center text-sm text-pos-muted">{{ __('No members found') }}</li>
      </x-ui.list>
      @if (\Illuminate\Support\Facades\Route::has('app.members.create') && $this->allows('create member'))
        <div x-show="online">
          <x-ui.button variant="secondary" block icon="heroicon-m-plus" :href="route('app.members.create')">{{ __('New member') }}</x-ui.button>
        </div>
      @endif
    </div>
  </x-ui.sheet>
@endif

<x-ui.sheet name="table" :title="__('Table')">
  <x-ui.list>
    <x-ui.list-item :title="__('No table')" @click="selectTable(null)" data-test="pos-table-none">
      <x-slot:trailing><x-ui.badge color="primary" x-show="ready && !order.table_id">{{ __('Selected') }}</x-ui.badge></x-slot:trailing>
    </x-ui.list-item>
    <template x-for="item in (ready ? s.tables : [])" :key="item.id">
      <x-ui.list-item bind-title="item.number" @click="selectTable(item.id)" x-bind:data-test="'pos-table-' + item.id">
        <x-slot:trailing><x-ui.badge color="primary" x-show="Number(order.table_id) === Number(item.id)">{{ __('Selected') }}</x-ui.badge></x-slot:trailing>
      </x-ui.list-item>
    </template>
  </x-ui.list>
</x-ui.sheet>

@if ($this->discountEnabled())
  <x-ui.sheet name="discount" :title="__('Discount')">
    <x-ui.money-input keypad model="discountAmount" :label="__('Manual Discount')" data-test="pos-discount-input" />
    <p x-show="ready && order.voucher" class="mt-2 text-xs text-pos-muted">{{ __('A manual discount replaces the voucher.') }}</p>
    <x-slot:footer>
      <x-ui.button block @click="applyDiscount()" data-test="pos-discount-apply">{{ __('Apply') }}</x-ui.button>
    </x-slot:footer>
  </x-ui.sheet>
@endif

@if ($this->voucherEnabled())
  <x-ui.sheet name="voucher" :title="__('Voucher')">
    <div class="space-y-4">
      <x-ui.input x-model="voucherCode" :label="__('Voucher code')" autocapitalize="characters" data-test="pos-voucher-input" />
      <p x-show="voucherError" x-text="voucherError" class="text-sm text-pos-danger" data-test="pos-voucher-error"></p>
      <div x-show="availableVouchers.length > 0">
        <x-ui.section-header :title="__('Available vouchers')" />
        <x-ui.list inset>
          <template x-for="voucher in availableVouchers" :key="voucher.id">
            <x-ui.list-item icon="heroicon-o-ticket" bind-title="voucher.code" bind-subtitle="voucher.name || ''" @click="applyVoucher(voucher.code)"
              x-bind:data-test="'pos-voucher-' + voucher.id" />
          </template>
        </x-ui.list>
      </div>
    </div>
    <x-slot:footer>
      <div class="flex gap-2">
        <x-ui.button variant="ghost" class="text-pos-danger" x-show="ready && order.voucher" @click="removeVoucher()">{{ __('Remove') }}</x-ui.button>
        <x-ui.button class="flex-1" @click="applyVoucher()" x-bind:disabled="busy === 'voucher' || !online" data-test="pos-voucher-apply">{{ __('Apply') }}</x-ui.button>
      </div>
    </x-slot:footer>
  </x-ui.sheet>
@endif

@if ($this->allows('use friend price'))
  <x-ui.sheet name="custom-total" :title="__('Custom total')">
    <div class="space-y-4">
      <p class="text-sm text-pos-muted">
        {{ __('Normal total') }}: <span class="pos-num font-semibold" x-text="ready ? money(totals.normal_amount_due) : ''"></span>
      </p>
      <div>
        <x-ui.money-input keypad model="customTotal" :label="__('Custom total')" required data-test="pos-custom-total-input" />
        <p x-show="friendErrors.custom_total" x-text="friendErrors.custom_total" class="mt-1 text-xs text-pos-danger"></p>
      </div>
      <div>
        <x-ui.input x-model="friendReason" :label="__('Reason')" maxlength="255" required data-test="pos-friend-reason-input" />
        <p x-show="friendErrors.friend_reason" x-text="friendErrors.friend_reason" class="mt-1 text-xs text-pos-danger"></p>
      </div>
    </div>
    <x-slot:footer>
      <div class="flex gap-2">
        <x-ui.button variant="ghost" class="text-pos-danger" x-show="ready && order.friend" @click="clearCustomTotal()">{{ __('Remove') }}</x-ui.button>
        <x-ui.button class="flex-1" @click="applyCustomTotal()" x-bind:disabled="busy === 'custom-total' || !online" data-test="pos-custom-total-apply">{{ __('Apply') }}</x-ui.button>
      </div>
    </x-slot:footer>
  </x-ui.sheet>
@endif

<x-ui.sheet name="note" :title="__('Order note')">
  <x-ui.textarea x-model="orderNote" :label="__('Note')" rows="3" maxlength="255" data-test="pos-note-input" />
  <x-slot:footer>
    <x-ui.button block @click="saveNote()" data-test="pos-note-save">{{ __('Save') }}</x-ui.button>
  </x-slot:footer>
</x-ui.sheet>

<x-ui.confirm-sheet name="clear-cart" :title="__('Clear the cart?')" :message="__('All items and order details are removed.')"
  confirm="clear()" danger :confirm-label="__('Clear')" />
