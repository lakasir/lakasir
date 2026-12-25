{{--
  Alpine-only number field driven by <x-ui.keypad> (no Livewire, no on-screen keyboard).
  <x-ui.keypad-field model="received" label="Cash received" money />
  model: an assignable Alpine expression in the surrounding scope (a getter/setter works too).
  money: group the shown value (12.500) and prefix the currency. min: applied when the keypad closes empty.
--}}
@props([
    'model',
    'label' => null,
    'money' => false,
    'min' => null,
    'currency' => null,
])
@php
  $currency ??= $money ? \App\Models\Tenants\Setting::get('currency', 'IDR') : null;
@endphp
<div x-data="{
    open: false,
    buffer: '',
    uid: Math.random().toString(36).slice(2),
    locale: String(window.lakasirLocale || 'en').replace('_', '-'),
    shown() {
        const v = {{ $model }};
        if (v === null || v === undefined || v === '') return '';
        return @js($money) ? new Intl.NumberFormat(this.locale, { maximumFractionDigits: 2 }).format(Number(v)) : String(v);
    },
    toggle() {
        if (this.open) return this.close();
        const v = {{ $model }};
        this.buffer = v === null || v === undefined || v === '' || Number(v) === 0 ? '' : String(Number(v));
        this.open = true;
        this.$dispatch('app-keypad-open', this.uid);
    },
    close() {
        if (this.open && this.buffer === '' && @js($min) !== null) {{ $model }} = @js($min);
        this.open = false;
    },
    init() {
        this.$watch('buffer', b => { if (this.open) {{ $model }} = b; });
    },
}" @app-keypad-open.window="if ($event.detail !== uid) close()" {{ $attributes->only('class') }}>
  @if ($label)
    <span class="mb-2 block text-sm font-medium">{{ $label }}</span>
  @endif
  <button type="button" @click="toggle()" :aria-expanded="open"
    class="flex h-11 w-full items-center border border-pos-input-border bg-pos-surface px-3 text-left"
    :class="open && '!border-pos-primary'" {{ $attributes->except('class') }}>
    @if ($currency)
      <span class="mr-3 text-sm text-pos-muted">{{ $currency }}</span>
    @endif
    <span class="pos-num flex-1 text-right text-sm font-semibold" x-text="shown() || '0'" :class="shown() === '' && 'font-normal text-pos-muted'"></span>
  </button>
  <div x-cloak x-show="open" class="mt-2 space-y-2">
    <x-ui.keypad model="buffer" x-on:app-keypad-enter="close()" />
    <x-ui.button type="button" variant="secondary" block @click="close()">{{ __('Done') }}</x-ui.button>
  </div>
</div>
