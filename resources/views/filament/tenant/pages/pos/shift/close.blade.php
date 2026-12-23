{{--
  Close shift: blind count (expected cash hidden) → confirm → summary. Owner: shift area.
  Shown by the shell while screen === 'close-shift'; startCloseShift() bumps $shiftCloseRun so the Alpine state starts over.
--}}
@php
  $closed = $shiftSummary !== null;
@endphp
<div class="flex h-full flex-col" wire:key="pos-shift-close-{{ $shiftCloseRun }}" x-data="{ counted: '', step: 'count' }">
  {{-- Top bar --}}
  <header class="flex h-14 shrink-0 items-center gap-2 border-b border-pos-border bg-pos-surface px-4">
    @unless ($closed)
      <button type="button" class="-ml-1 p-1 text-pos-muted hover:text-pos-text" aria-label="{{ __('Back') }}"
        wire:loading.remove wire:target="closeShift" @click="screen = 'catalog'" data-test="pos-close-shift-back">
        <x-filament::icon icon="heroicon-m-arrow-left" class="h-5 w-5" />
      </button>
    @endunless
    <h2 class="truncate text-base font-semibold">{{ $closed ? __('Shift summary') : __('Close shift') }}</h2>
  </header>

  <div class="min-h-0 flex-1 overflow-y-auto px-4 py-4">
    <div class="mx-auto w-full max-w-xl">
      @if ($closed)
        @if ($shiftClosedElsewhere)
          <div class="mb-3 flex items-center gap-3 bg-pos-primary-soft p-3 text-sm" data-test="pos-shift-closed-elsewhere">
            <x-filament::icon icon="heroicon-o-information-circle" class="h-5 w-5 shrink-0 text-pos-primary" />
            {{ __('This shift was already closed by someone else.') }}
          </div>
        @endif
        @include('filament.tenant.pages.pos.shift.summary', ['summary' => $shiftSummary])
      @elseif ($shiftDrawerId === null)
        <div class="py-16 text-center text-pos-muted" data-test="pos-no-open-shift">
          <x-filament::icon icon="heroicon-o-information-circle" class="mx-auto mb-2 h-8 w-8" />
          {{ __('No shift is open.') }}
        </div>
      @else
        {{-- Closing --}}
        <div wire:loading.flex wire:target="closeShift" class="items-center justify-center py-24">
          <x-filament::loading-indicator class="h-8 w-8 text-pos-primary" />
        </div>

        <div wire:loading.remove wire:target="closeShift">
          <div class="mb-5 text-center">
            <div class="mx-auto mb-3 flex h-14 w-14 items-center justify-center rounded-full bg-pos-primary-soft text-pos-primary">
              <x-filament::icon icon="heroicon-o-calculator" class="h-7 w-7" />
            </div>
            <h3 class="text-lg font-semibold">{{ __('Count the drawer') }}</h3>
            <p class="mt-1 text-sm text-pos-muted">{{ __('Count the cash in the drawer and enter the amount.') }}</p>
            @if ($label = $this->shiftOpenedLabel())
              <p class="mt-1 text-sm text-pos-muted" data-test="pos-shift-opened">{{ $label }}</p>
            @endif
          </div>

          <label class="mb-2 block text-sm text-pos-muted">{{ __('Counted cash') }}</label>
          <div tabindex="0" class="mb-3 border border-pos-input-border bg-pos-fill px-4 py-3 text-right text-2xl font-semibold pos-num outline-none focus-visible:ring-2 focus-visible:ring-pos-primary"
            :class="counted === '' && 'text-pos-muted'" x-text="(window.posMoney || String)(Number(counted || 0))"
            data-test="pos-counted-cash">0</div>

          <div x-show="step === 'count'">
            <x-pos.keypad model="counted" x-on:pos-keypad-enter="$refs.closeShiftSubmit.click()" />
          </div>

          {{-- Confirm --}}
          <div x-cloak x-show="step === 'confirm'" class="border border-pos-border bg-pos-surface p-4"
            data-test="pos-close-shift-confirm">
            <p class="font-semibold">{{ __('Close shift') }}</p>
            <p class="mt-1 text-sm text-pos-muted"
              x-text="@js(__('Close the shift with :amount counted? Selling stops until a new shift is opened.', ['amount' => '__AMOUNT__'])).replace('__AMOUNT__', (window.posMoney || String)(Number(counted || 0)))">
            </p>
          </div>
        </div>
      @endif
    </div>
  </div>

  {{-- Bottom bar --}}
  <div class="shrink-0 border-t border-pos-border bg-pos-surface px-4 py-3">
    <div class="mx-auto flex w-full max-w-xl flex-col gap-2">
      @if ($closed)
        <button type="button" class="flex h-11 items-center justify-center gap-2 border border-pos-border px-4 font-semibold hover:bg-pos-fill disabled:opacity-50"
          wire:loading.attr="disabled" wire:target="printShiftReport"
          @click="posPrint('shift', {{ (int) $shiftSummary['id'] }})" data-test="pos-print-shift-report">
          <x-filament::icon icon="heroicon-m-printer" class="h-5 w-5" />
          {{ __('Print shift report') }}
        </button>
        <button type="button" class="h-11 bg-pos-primary px-4 font-semibold text-white"
          @click="screen = 'catalog'; $wire.finishCloseShift()" data-test="pos-close-shift-done">
          {{ __('Done') }}
        </button>
      @elseif ($shiftDrawerId !== null)
        <button type="button" x-show="step === 'count'" class="h-11 bg-pos-primary px-4 font-semibold text-white"
          @click="step = 'confirm'" x-ref="closeShiftSubmit" data-test="pos-close-shift-submit">
          {{ __('Close shift') }}
        </button>
        <div x-cloak x-show="step === 'confirm'" class="grid grid-cols-2 gap-2" wire:loading.remove wire:target="closeShift">
          <button type="button" class="h-11 border border-pos-border px-4 font-semibold hover:bg-pos-fill"
            @click="step = 'count'">
            {{ __('Cancel') }}
          </button>
          <button type="button" class="h-11 bg-pos-danger px-4 font-semibold text-white disabled:opacity-50"
            wire:loading.attr="disabled" wire:target="closeShift" @click="$wire.closeShift(counted || '0')"
            data-test="pos-close-shift-confirm-submit">
            {{ __('Close shift') }}
          </button>
        </div>
      @else
        <button type="button" class="h-11 border border-pos-border px-4 font-semibold hover:bg-pos-fill"
          @click="screen = 'catalog'">
          {{ __('Back') }}
        </button>
      @endif
    </div>
  </div>
</div>
