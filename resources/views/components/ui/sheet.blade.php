{{--
  Bottom sheet below 840px, centred dialog at 840px and up (port of x-pos.sheet).
  Put it in the page view; one sheet is open at a time (the layout's Alpine `sheet`).

  Open:  Alpine `sheet = 'name'` · PHP `$this->openSheet('name')` · `$dispatch('app-open-sheet', { name: 'name' })`
  Close: `sheet = null` · PHP `$this->closeSheet()`
  Props: name, title, dismissable (false: no close button, backdrop/Escape ignored), width.
  Slots: default (scrolls), footer (sticky actions).
--}}
@props([
    'name',
    'title' => null,
    'dismissable' => true,
    'width' => 'max-w-[560px]',
])

<div x-cloak x-show="sheet === @js($name)" x-transition.opacity.duration.150ms
  @if ($dismissable) @keydown.escape.window="if (sheet === @js($name)) sheet = null" @endif
  class="fixed inset-x-0 top-0 z-40 flex items-end justify-center pos:items-center" role="dialog" aria-modal="true"
  style="bottom: var(--pos-kb, 0px)" @if ($title) aria-label="{{ $title }}" @endif data-sheet="{{ $name }}">
  <div class="absolute inset-0 bg-black/40" @if ($dismissable) @click="sheet = null" @endif></div>

  <div
    {{ $attributes->class([
        'relative flex max-h-[calc(var(--pos-vh,100dvh)*0.92)] w-full flex-col bg-pos-surface shadow-xl pos:max-h-[85dvh]',
        $width,
    ]) }}
    x-show="sheet === @js($name)" data-app-dialog-panel x-transition:enter="transition ease-out duration-200"
    x-transition:enter-start="translate-y-full pos:translate-y-0 pos:scale-95"
    x-transition:enter-end="translate-y-0 pos:scale-100">
    @if ($title || $dismissable || isset($heading))
      <div class="flex items-center gap-2 border-b border-pos-border px-4 py-3" data-app-dialog-header>
        <h2 class="flex-1 text-base font-semibold">{{ $heading ?? $title }}</h2>
        @if ($dismissable)
          <button type="button" class="p-1 text-pos-muted hover:text-pos-text" @click="sheet = null"
            aria-label="{{ __('Close') }}">
            <x-ui.icon name="heroicon-m-x-mark" class="h-5 w-5" />
          </button>
        @endif
      </div>
    @endif

    <div class="flex-1 overflow-y-auto px-4 py-4">
      {{ $slot }}
    </div>

    @isset($footer)
      <div class="border-t border-pos-border px-4 py-3 pb-[max(0.75rem,env(safe-area-inset-bottom))]">
        {{ $footer }}
      </div>
    @endisset
  </div>
</div>
