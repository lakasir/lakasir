{{--
  POS v2 amount keypad (mobile app: payment keypad). Whole amounts only.

  <div x-data="{ amount: '' }">
    <x-pos.keypad model="amount" />
  </div>

  `model` names an Alpine variable (a digit string, '' = 0) in the surrounding scope.
  Keys: 1-9, 000, 0, ⌫ (long-press ⌫ clears). Max 12 digits.
--}}
@props(['model'])

<div class="grid grid-cols-3 gap-2 select-none" x-data="{
    press(key) {
        let v = String({{ $model }} ?? '');
        if (key === 'back') { v = v.slice(0, -1); }
        else if ((v + key).replace(/^0+/, '').length <= 12) { v = (v + key).replace(/^0+(?=\d)/, ''); }
        {{ $model }} = v === '0' || v === '000' ? '' : v;
    },
    timer: null,
}" {{ $attributes }}>
  @foreach (['1', '2', '3', '4', '5', '6', '7', '8', '9', '000', '0'] as $key)
    <button type="button" class="h-12 border border-pos-border bg-pos-surface text-lg font-semibold pos-num active:bg-pos-fill"
      @click="press(@js($key))" data-key="{{ $key }}">{{ $key }}</button>
  @endforeach
  <button type="button" class="flex h-12 items-center justify-center border border-pos-border bg-pos-surface active:bg-pos-fill"
    @click="press('back')" @pointerdown="timer = setTimeout(() => { {{ $model }} = ''; timer = null }, 600)"
    @pointerup="clearTimeout(timer)" @pointerleave="clearTimeout(timer)" aria-label="{{ __('Delete') }}"
    data-key="back">
    <x-filament::icon icon="heroicon-m-backspace" class="h-6 w-6" />
  </button>
</div>
