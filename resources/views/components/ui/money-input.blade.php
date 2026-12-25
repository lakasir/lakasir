{{--
  <x-ui.money-input wire:model="form.selling_price" label="Selling price" />
  Shows the amount grouped (12.500) while the Livewire property holds the plain number (12500).
  Decimal comma or dot accepted. Add .live on wire:model to send on every key.
  `keypad`: no on-screen keyboard; tapping the field opens an inline <x-ui.keypad> (cashier screens).
  model: an assignable Alpine expression instead of wire:model (local-first cashier).
--}}
@props([
    'label' => null,
    'hint' => null,
    'error' => null,
    'required' => false,
    'currency' => null,
    'keypad' => false,
    'placeholder' => null,
    'model' => null,
])
@php
  $wireModel = $attributes->wire('model');
  $alpine = $model;
  $model = $alpine ? null : $wireModel->value();
  $live = $wireModel->hasModifier('live');
  $errorKey = $error ?? $model;
  $id = $attributes->get('id') ?? 'f-' . str_replace(['.', ' '], '-', (string) ($model ?? $alpine));
  $currency ??= \App\Models\Tenants\Setting::get('currency', 'IDR');
  $invalid = $errorKey && $errors->has($errorKey);
@endphp
<x-ui.field :label="$label" :for="$id" :error="$errorKey" :hint="$hint" :required="$required">
  <div x-data="{
      @if ($alpine)
      get value() { return {{ $alpine }} },
      set value(v) { {{ $alpine }} = v },
      @else
      get value() { return this.$wire.get(@js($model)) },
      set value(v) { this.$wire.set(@js($model), v, @js($live)) },
      @endif
      display: '',
      open: false,
      buffer: '',
      uid: Math.random().toString(36).slice(2),
      locale: String(window.lakasirLocale || 'en').replace('_', '-'),
      format(v) {
          if (v === null || v === undefined || v === '') return '';
          const n = Number(v);
          return isNaN(n) ? '' : new Intl.NumberFormat(this.locale, { maximumFractionDigits: 2 }).format(n);
      },
      parse(text) {
          const decimal = new Intl.NumberFormat(this.locale).format(1.1).charAt(1);
          const clean = text.replace(new RegExp('[^0-9' + (decimal === ',' ? ',' : '.') + ']', 'g'), '').replace(',', '.');
          return clean === '' ? null : Number(clean);
      },
      toggle() {
          this.open = !this.open;
          if (!this.open) return;
          this.buffer = this.value === null || this.value === undefined || Number(this.value) === 0 ? '' : String(Number(this.value));
          this.$dispatch('app-keypad-open', this.uid);
      },
      init() {
          this.display = this.format(this.value);
          this.$watch('value', v => {
              if (this.open && Number(this.buffer || 0) !== Number(v || 0)) this.buffer = v === null || v === undefined || Number(v) === 0 ? '' : String(Number(v));
              if (this.open || document.activeElement !== this.$refs.input) this.display = this.format(v);
          });
          this.$watch('buffer', b => { if (this.open) this.value = b === '' ? null : Number(b); });
      },
  }" @app-keypad-open.window="if ($event.detail !== uid) open = false">
    <div @class([
        'flex h-11 items-center border bg-pos-surface focus-within:border-pos-primary',
        'border-pos-danger' => $invalid,
        'border-pos-input-border' => !$invalid,
    ]) @if ($keypad) :class="open && '!border-pos-primary'" @endif>
      <span class="pl-3 text-sm text-pos-muted">{{ $currency }}</span>
      @if ($keypad)
        <button type="button" id="{{ $id }}" @click="toggle()" :aria-expanded="open"
          {{ $attributes->whereDoesntStartWith('wire:model')->except('id')->class(['pos-num h-full min-w-0 flex-1 px-3 text-right text-sm font-semibold text-pos-text']) }}>
          <span x-show="display !== ''" x-text="display"></span>
          <span x-show="display === ''" class="font-normal text-pos-muted">{{ $placeholder ?? '0' }}</span>
        </button>
      @else
        <input x-ref="input" id="{{ $id }}" type="text" inputmode="decimal" autocomplete="off" x-model="display"
          @input="value = parse(display)" @blur="display = format(value)" @required($required)
          @if ($placeholder) placeholder="{{ $placeholder }}" @endif
          {{ $attributes->whereDoesntStartWith('wire:model')->except('id')->class(['pos-num h-full min-w-0 flex-1 border-0 bg-transparent px-3 text-right text-sm font-semibold text-pos-text focus:ring-0']) }} />
      @endif
    </div>
    @if ($keypad)
      <div x-cloak x-show="open" class="mt-2 space-y-2">
        <x-ui.keypad model="buffer" x-on:app-keypad-enter="open = false" />
        <x-ui.button type="button" variant="secondary" block @click="open = false">{{ __('Done') }}</x-ui.button>
      </div>
    @endif
  </div>
</x-ui.field>
