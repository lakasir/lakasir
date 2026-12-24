{{--
  Long-shift reminder: polls app.shift.reminder (JSON, ShiftReminderController) every minute while the page is
  visible, never wire:poll. Hidden while a sheet is open. Snooze → snoozeShiftReminder() (RemindsShift).
--}}
@php
  $posShift = app(\App\Services\MobileApp\Pos\PosShift::class);
@endphp
@if ($posShift->reminderEnabled())
  <div x-data="{
      due: false,
      openedAt: null,
      hours: 0,
      busy: false,
      timer: null,
      init() {
          this.check();
          this.timer = setInterval(() => this.check(), 60000);
      },
      destroy() {
          clearInterval(this.timer);
      },
      async check() {
          if (this.busy || document.visibilityState !== 'visible') return;
          this.busy = true;
          try {
              const res = await fetch(@js(route('app.shift.reminder')), { headers: { Accept: 'application/json' } });
              if (res.ok) {
                  const data = await res.json();
                  this.due = data.due;
                  this.openedAt = data.opened_at;
                  this.hours = data.hours;
              }
          } catch (e) {
          } finally {
              this.busy = false;
          }
      },
      openedTime() {
          return this.openedAt ? new Intl.DateTimeFormat(String(window.lakasirLocale || 'en').replace('_', '-'), {
              hour: '2-digit', minute: '2-digit', hourCycle: 'h23', timeZone: @js($posShift->timezone()),
          }).format(new Date(this.openedAt)) : '';
      },
      keepOpen(minutes) {
          this.due = false;
          $wire.snoozeShiftReminder(minutes);
      },
  }" @visibilitychange.document="check()">
    <div x-cloak x-show="due && sheet === null" x-transition.opacity.duration.150ms
      class="fixed inset-0 z-50 flex items-center justify-center px-4" role="dialog" aria-modal="true"
      aria-label="{{ __('This shift is still open') }}" data-test="pos-shift-reminder">
      <div class="absolute inset-0 bg-black/40"></div>
      <div class="relative w-full max-w-sm space-y-4 bg-pos-surface p-6 shadow-xl">
        <div class="text-center">
          <div class="mx-auto mb-3 flex h-14 w-14 items-center justify-center rounded-full bg-pos-primary-soft text-pos-primary">
            <x-ui.icon name="heroicon-o-clock" class="h-7 w-7" />
          </div>
          <h2 class="text-lg font-semibold">{{ __('This shift is still open') }}</h2>
          <p class="mt-1 text-sm text-pos-muted"
            x-text="@js(__('Opened at :time, open for :hours hours.')).replace(':time', openedTime()).replace(':hours', Math.floor(hours))"></p>
        </div>
        @if ($this->allows('close cash drawer'))
          <x-ui.button block :href="route('app.shift.close')" data-test="pos-shift-reminder-close">{{ __('Close shift') }}</x-ui.button>
        @endif
        <p class="text-center text-xs text-pos-muted">{{ __('Need a moment longer?') }}</p>
        <div class="grid grid-cols-3 gap-2">
          @foreach ([15, 30, 60] as $minutes)
            <x-ui.button variant="secondary" size="sm" @click="keepOpen({{ $minutes }})"
              data-test="pos-shift-reminder-snooze-{{ $minutes }}">
              {{ trans_choice(':count minute|:count minutes', $minutes, ['count' => $minutes]) }}
            </x-ui.button>
          @endforeach
        </div>
      </div>
    </div>
  </div>
@endif
