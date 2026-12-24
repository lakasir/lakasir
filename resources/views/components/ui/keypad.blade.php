{{--
  Amount keypad (port of x-pos.keypad). Amounts, "." for cents.

  <div x-data="{ amount: '' }">
    <x-ui.keypad model="amount" x-on:app-keypad-enter="$wire.pay(amount)" />
  </div>

  model: an Alpine variable (digit string, '' = 0) in the surrounding scope.
  Keys 1-9, 000, 0, ., ⌫ (long-press clears). Max 12 digits. Physical keyboard works while visible.
  Enter dispatches `app-keypad-enter`.
--}}
@props(['model'])

<div class="grid grid-cols-3 gap-2 select-none" x-data="{
    press(key) {
        let v = String({{ $model }} ?? '');
        if (key === 'back') { v = v.slice(0, -1); }
        else if (key === '.') { if (v.includes('.')) return; v = v === '' ? '0.' : v + '.'; }
        else if (key === '000' && v.includes('.')) { return; }
        else if ((v + key).replace(/^0+/, '').length <= 12) { v = (v + key).replace(/^0+(?=\d)/, ''); }
        {{ $model }} = v === '0' || v === '000' ? '' : v;
    },
    timer: null,
    keyboard(e) {
        const el = e.target;
        const typing = el && (el.isContentEditable || ['INPUT', 'TEXTAREA', 'SELECT'].includes(el.tagName));
        if (this.$el.offsetParent === null || typing || e.ctrlKey || e.metaKey || e.altKey || e.isComposing) return;
        if (/^[0-9]$/.test(e.key)) this.press(e.key);
        else if (e.key === '.' || e.key === ',') this.press('.');
        else if (e.key === 'Backspace') this.press('back');
        else if (e.key === 'Enter') { if (!e.repeat) this.$dispatch('app-keypad-enter'); }
        else return;
        e.preventDefault();
        e.stopPropagation();
    },
}" @keydown.window.capture="keyboard($event)" {{ $attributes }}>
  @foreach (['1', '2', '3', '4', '5', '6', '7', '8', '9', '000', '0', '.'] as $key)
    <button type="button" class="pos-num h-12 border border-pos-border bg-pos-surface text-lg font-semibold active:bg-pos-fill"
      @click="press(@js($key))" data-key="{{ $key }}">{{ $key }}</button>
  @endforeach
  <button type="button" class="col-span-3 flex h-12 items-center justify-center border border-pos-border bg-pos-surface active:bg-pos-fill"
    @click="press('back')" @pointerdown="timer = setTimeout(() => { {{ $model }} = ''; timer = null }, 600)"
    @pointerup="clearTimeout(timer)" @pointerleave="clearTimeout(timer)" aria-label="{{ __('Delete') }}" data-key="back">
    <x-ui.icon name="heroicon-m-backspace" class="h-6 w-6" />
  </button>
</div>
