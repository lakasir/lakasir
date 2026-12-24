{{-- Cash in / out sheet: money put in or taken out of the open drawer outside a sale. Owner: shift area. --}}
@php
  $inputClass = 'block w-full border border-pos-input-border bg-pos-surface px-3 h-11 text-sm focus:border-pos-primary focus:ring-0';
  $primaryButton = 'flex h-11 flex-1 items-center justify-center gap-2 bg-pos-primary px-4 font-semibold text-white disabled:opacity-50';
  $secondaryButton = 'flex h-11 flex-1 items-center justify-center border border-pos-border px-4 font-semibold disabled:opacity-50';
@endphp
<div x-data="{ type: 'out', amount: '', reason: '' }">
  <x-pos.sheet name="cash-movement" :title="__('Cash in / out')">
    <div class="space-y-4">
      <div class="grid grid-cols-2 gap-2">
        @foreach (\App\Enums\CashMovementType::cases() as $case)
          <button type="button" class="h-11 border px-4 font-semibold"
            :class="type === @js($case->value) ? 'border-pos-primary bg-pos-primary-soft text-pos-primary' : 'border-pos-border'"
            @click="type = @js($case->value)" data-test="pos-cash-movement-{{ $case->value }}">
            {{ $case->label() }}
          </button>
        @endforeach
      </div>

      <div>
        <span class="mb-1 block text-sm text-pos-muted">{{ __('Amount') }}</span>
        <div tabindex="0"
          class="mb-3 border border-pos-input-border bg-pos-fill px-4 py-3 text-right text-2xl font-semibold pos-num outline-none focus-visible:ring-2 focus-visible:ring-pos-primary"
          :class="amount === '' && 'text-pos-muted'" x-text="(window.posMoney || String)(Number(amount || 0))"
          data-test="pos-cash-movement-amount">0</div>
        <x-pos.keypad model="amount" x-on:pos-keypad-enter="$refs.movementSubmit.click()" />
      </div>

      <label class="block">
        <span class="mb-1 block text-sm text-pos-muted">{{ __('Reason') }}</span>
        <input type="text" maxlength="255" x-model="reason" class="{{ $inputClass }}"
          placeholder="{{ __('e.g. parking, drinking water') }}" data-test="pos-cash-movement-reason">
      </label>
    </div>

    <x-slot:footer>
      <div class="flex gap-2">
        <button type="button" class="{{ $secondaryButton }}" @click="sheet = null">{{ __('Cancel') }}</button>
        <button type="button" class="{{ $primaryButton }}" wire:loading.attr="disabled" wire:target="recordCashMovement"
          :disabled="reason.trim() === '' || !(Number(amount) > 0)"
          @click="$wire.recordCashMovement(type, amount || '0', reason).then(ok => { if (ok) { sheet = null; amount = ''; reason = ''; } })"
          x-ref="movementSubmit" data-test="pos-cash-movement-submit">
          {{ __('Save') }}
        </button>
      </div>
    </x-slot:footer>
  </x-pos.sheet>
</div>
