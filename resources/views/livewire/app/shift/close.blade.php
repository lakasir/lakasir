{{-- Close shift (app.shift.close): blind count → confirm → summary. --}}
@php
  $closed = $summary !== null;
@endphp
<div data-test="pos-close-shift" x-data="{ counted: '', step: 'count' }">
  <x-ui.top-bar :title="$closed ? __('Shift summary') : __('Close shift')" :back="$closed ? null : route('app.pos')" />

  <x-ui.page>
    @if ($closed)
      @if ($closedElsewhere)
        <x-ui.card data-test="pos-shift-closed-elsewhere">
          <p class="text-sm">{{ __('This shift was already closed by someone else.') }}</p>
        </x-ui.card>
      @endif
      @include('livewire.app.shift.partials.summary', ['summary' => $summary])
      <x-ui.action-bar>
        <x-ui.button variant="secondary" class="flex-1" icon="heroicon-m-printer"
          @click="appPosPrint('shift', {{ (int) $summary['id'] }})" data-test="pos-print-shift-report">{{ __('Print shift report') }}</x-ui.button>
        <x-ui.button class="flex-1" :href="route('app.pos')" data-test="pos-close-shift-done">{{ __('Done') }}</x-ui.button>
      </x-ui.action-bar>
    @elseif ($drawerId === null)
      <x-ui.empty-state icon="heroicon-o-information-circle" :title="__('No shift is open.')" data-test="pos-no-open-shift">
        <x-ui.button variant="secondary" :href="route('app.pos')">{{ __('Back') }}</x-ui.button>
      </x-ui.empty-state>
    @else
      <div class="mx-auto max-w-md space-y-4">
        <div class="text-center">
          <div class="mx-auto mb-3 flex h-14 w-14 items-center justify-center rounded-full bg-pos-primary-soft text-pos-primary">
            <x-ui.icon name="heroicon-o-calculator" class="h-7 w-7" />
          </div>
          <h2 class="text-lg font-semibold">{{ __('Count the drawer') }}</h2>
          <p class="mt-1 text-sm text-pos-muted">{{ __('Count the cash in the drawer and enter the amount.') }}</p>
          @if ($label = $this->shift->openedLabel())
            <p class="mt-1 text-sm text-pos-muted" data-test="pos-shift-opened">{{ $label }}</p>
          @endif
        </div>
        <x-ui.field :label="__('Counted cash')">
          <div class="border border-pos-input-border bg-pos-fill px-4 py-3 text-right text-2xl font-semibold pos-num"
            :class="counted === '' && 'text-pos-muted'" x-text="appMoney(counted || 0)" data-test="pos-counted-cash"></div>
        </x-ui.field>
        <div x-show="step === 'count'">
          <x-ui.keypad model="counted" x-on:app-keypad-enter="step = 'confirm'" />
        </div>
        <x-ui.card x-cloak x-show="step === 'confirm'" data-test="pos-close-shift-confirm">
          <p class="font-semibold">{{ __('Close shift') }}</p>
          <p class="mt-1 text-sm text-pos-muted"
            x-text="@js(__('Close the shift with :amount counted? Selling stops until a new shift is opened.', ['amount' => '__AMOUNT__'])).replace('__AMOUNT__', appMoney(counted || 0))"></p>
        </x-ui.card>
      </div>
      <x-ui.action-bar>
        <x-ui.button x-show="step === 'count'" block @click="step = 'confirm'" data-test="pos-close-shift-submit">{{ __('Close shift') }}</x-ui.button>
        <x-ui.button x-cloak x-show="step === 'confirm'" variant="ghost" class="flex-1" @click="step = 'count'">{{ __('Cancel') }}</x-ui.button>
        <x-ui.button x-cloak x-show="step === 'confirm'" variant="danger" class="flex-1" loading="closeShift"
          @click="$wire.closeShift(counted || '0')" data-test="pos-close-shift-confirm-submit">{{ __('Close shift') }}</x-ui.button>
      </x-ui.action-bar>
    @endif
  </x-ui.page>

  @include('livewire.app.pos.partials.print')
</div>
