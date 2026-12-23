{{-- Open-shift gate: replaces the catalog and cart while the store uses cash drawers and none is open. Owner: shift area. --}}
<div class="flex min-h-[calc(100dvh-3.5rem)] items-center justify-center px-4 py-6" data-test="pos-shift-gate">
  <div class="w-full max-w-md border border-pos-border bg-pos-surface p-6">
    @if (can('open cash drawer'))
      <div x-data="{ cash: '' }" data-test="pos-open-shift">
        <div class="mb-5 text-center">
          <div class="mx-auto mb-3 flex h-14 w-14 items-center justify-center rounded-full bg-pos-primary-soft text-pos-primary">
            <x-filament::icon icon="heroicon-o-banknotes" class="h-7 w-7" />
          </div>
          <h2 class="text-lg font-semibold">{{ __('Start a shift') }}</h2>
          <p class="mt-1 text-sm text-pos-muted">
            {{ __('Count the cash in the drawer and enter it to start selling.') }}
          </p>
        </div>

        <label class="mb-2 block text-sm text-pos-muted">{{ __('Starting cash') }}</label>
        <div tabindex="0" class="mb-3 border border-pos-input-border bg-pos-fill px-4 py-3 text-right text-2xl font-semibold pos-num outline-none focus-visible:ring-2 focus-visible:ring-pos-primary"
          :class="cash === '' && 'text-pos-muted'" x-text="(window.posMoney || String)(Number(cash || 0))"
          data-test="pos-opening-cash">0</div>

        <x-pos.keypad model="cash" x-on:pos-keypad-enter="$refs.openShiftSubmit.click()" />

        <button type="button" class="mt-4 flex h-11 w-full items-center justify-center gap-2 bg-pos-primary px-4 font-semibold text-white disabled:opacity-50"
          wire:loading.attr="disabled" wire:target="openShift" @click="$wire.openShift(cash || '0')"
          x-ref="openShiftSubmit" data-test="pos-open-shift-submit">
          <x-filament::loading-indicator class="h-5 w-5" wire:loading wire:target="openShift" />
          {{ __('Open shift') }}
        </button>
      </div>
    @else
      <div class="text-center" data-test="pos-shift-ask-supervisor">
        <div class="mx-auto mb-3 flex h-14 w-14 items-center justify-center rounded-full bg-pos-fill text-pos-muted">
          <x-filament::icon icon="heroicon-o-lock-closed" class="h-7 w-7" />
        </div>
        <h2 class="text-lg font-semibold">{{ __('Start a shift') }}</h2>
        <p class="mt-1 text-sm text-pos-muted">{{ __('The shift is closed. Ask a supervisor to open it, then refresh.') }}</p>
        <button type="button" class="mt-5 inline-flex h-11 items-center justify-center gap-2 border border-pos-border px-4 font-semibold hover:bg-pos-fill disabled:opacity-50"
          wire:click="refreshShift" wire:loading.attr="disabled" wire:target="refreshShift" data-test="pos-shift-refresh">
          <x-filament::icon icon="heroicon-m-arrow-path" class="h-5 w-5" wire:loading.class="animate-spin"
            wire:target="refreshShift" />
          {{ __('Refresh') }}
        </button>
      </div>
    @endif
  </div>
</div>
