{{--
  <x-ui.stepper wire:model.live="qty" :min="1" :max="99" :step="1" label="Qty" />
  Number input with − / + buttons; the Livewire property stays a number.
  `keypad`: tapping the number opens an inline <x-ui.keypad> instead of the on-screen keyboard.
  model: an assignable Alpine expression instead of wire:model (local-first cashier); bind-max: an Alpine max.
--}}
@props([
    'label' => null,
    'error' => null,
    'min' => null,
    'max' => null,
    'step' => 1,
    'keypad' => false,
    'model' => null,
    'bindMax' => null,
])
@php
  $wireModel = $attributes->wire('model');
  $alpine = $model;
  $model = $alpine ? null : $wireModel->value();
  $live = $wireModel->hasModifier('live');
@endphp
<x-ui.field :label="$label" :error="$error ?? $model">
  <div x-data="{
      @if ($alpine)
      get value() { return {{ $alpine }} },
      set value(v) { {{ $alpine }} = v },
      @else
      get value() { return this.$wire.get(@js($model)) },
      set value(v) { this.$wire.set(@js($model), v, @js($live)) },
      @endif
      min: @js($min), step: @js($step),
      @if ($bindMax)
      get max() { return {{ $bindMax }} },
      @else
      max: @js($max),
      @endif
      open: false,
      buffer: '',
      uid: Math.random().toString(36).slice(2),
      clamp(v) {
          v = Number(v) || 0;
          if (this.min !== null) v = Math.max(this.min, v);
          if (this.max !== null) v = Math.min(this.max, v);
          return Math.round(v * 1000) / 1000;
      },
      add(d) { this.value = this.clamp((Number(this.value) || 0) + d * this.step); this.buffer = String(this.value); },
      toggle() {
          if (this.open) return this.close();
          this.open = true;
          this.buffer = '';
          this.$dispatch('app-keypad-open', this.uid);
      },
      close() {
          if (this.open && this.buffer !== '') this.value = this.clamp(this.buffer);
          this.open = false;
      },
  }" @app-keypad-open.window="if ($event.detail !== uid) close()">
    <div class="inline-flex h-11 items-stretch border border-pos-input-border bg-pos-surface" @if ($keypad) :class="open && '!border-pos-primary'" @endif>
      <button type="button" class="flex w-11 items-center justify-center text-pos-text hover:bg-pos-fill disabled:opacity-40"
        @click="add(-1)" :disabled="min !== null && Number(value) <= min" aria-label="{{ __('Decrease') }}">
        <x-ui.icon name="heroicon-m-minus" class="h-4 w-4" />
      </button>
      @if ($keypad)
        <button type="button" @click="toggle()" :aria-expanded="open"
          {{ $attributes->whereDoesntStartWith('wire:model')->class(['pos-num w-16 border-x border-pos-border text-center text-sm font-semibold']) }}>
          <span x-text="open && buffer !== '' ? buffer : value"></span>
        </button>
      @else
        <input type="number" inputmode="decimal" :value="value" @change="value = clamp($event.target.value)"
          {{ $attributes->whereDoesntStartWith('wire:model')->class(['pos-num w-16 border-0 border-x border-pos-border bg-transparent text-center text-sm font-semibold focus:ring-0']) }} />
      @endif
      <button type="button" class="flex w-11 items-center justify-center text-pos-text hover:bg-pos-fill disabled:opacity-40"
        @click="add(1)" :disabled="max !== null && Number(value) >= max" aria-label="{{ __('Increase') }}">
        <x-ui.icon name="heroicon-m-plus" class="h-4 w-4" />
      </button>
    </div>
    @if ($keypad)
      <div x-cloak x-show="open" class="mt-2 space-y-2">
        <x-ui.keypad model="buffer" x-on:app-keypad-enter="close()" />
        <x-ui.button type="button" variant="secondary" block @click="close()">{{ __('Done') }}</x-ui.button>
      </div>
    @endif
  </div>
</x-ui.field>
