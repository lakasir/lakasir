{{--
  Long-shift reminder: asks the cashier to close a shift open longer than shift_reminder_hours.
  Polls the JSON endpoint (ShiftReminderController), never wire:poll: a re-render ships ~100 KB per tick.
  A reminder only: nothing in the checkout path waits on it, and it stays hidden while a sheet is open so it
  can never cover the payment sheet. Owner: shift area.
--}}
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
        {{-- A parked POS in a background tab costs nothing; a slow request never stacks up behind itself. --}}
        if (this.busy || document.visibilityState !== 'visible') return;
        this.busy = true;
        try {
            const res = await fetch(@js(route('pos.shift-reminder')), { headers: { Accept: 'application/json' } });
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
        return this.openedAt ? new Intl.DateTimeFormat(@js(str_replace('_', '-', $locale)), {
            hour: '2-digit', minute: '2-digit', hourCycle: 'h23', timeZone: @js($this->shiftTimezone()),
        }).format(new Date(this.openedAt)) : '';
    },
    keepOpen(minutes) {
        this.due = false;
        this.$wire.snoozeShiftReminder(minutes);
    },
}" @visibilitychange.document="check()">
  <div x-cloak x-show="due && screen !== 'close-shift' && sheet === null" x-transition.opacity.duration.150ms
    class="fixed inset-0 z-50 flex items-center justify-center px-4" role="dialog" aria-modal="true"
    aria-label="{{ __('This shift is still open') }}" data-test="pos-shift-reminder">
    <div class="absolute inset-0 bg-black/40"></div>
    <div class="relative w-full max-w-sm bg-pos-surface p-6 shadow-xl">
      <div class="mb-5 text-center">
        <div class="mx-auto mb-3 flex h-14 w-14 items-center justify-center rounded-full bg-pos-primary-soft text-pos-primary">
          <x-filament::icon icon="heroicon-o-clock" class="h-7 w-7" />
        </div>
        <h2 class="text-lg font-semibold">{{ __('This shift is still open') }}</h2>
        <p class="mt-1 text-sm text-pos-muted"
          x-text="@js(__('Opened at :time, open for :hours hours.')).replace(':time', openedTime()).replace(':hours', Math.floor(hours))">
        </p>
      </div>
      <div class="flex flex-col gap-2">
        @if ($this->canCloseShift())
          <button type="button" class="flex h-11 w-full items-center justify-center bg-pos-primary px-4 font-semibold text-white"
            @click="due = false; screen = 'close-shift'; $wire.startCloseShift()" data-test="pos-shift-reminder-close">
            {{ __('Close shift') }}
          </button>
        @endif

        <p class="mt-1 text-center text-xs text-pos-muted">{{ __('Need a moment longer?') }}</p>
        <div class="grid grid-cols-3 gap-2">
          @foreach ([15, 30, 60] as $minutes)
            <button type="button" class="flex h-11 items-center justify-center border border-pos-border px-2 font-semibold hover:bg-pos-fill"
              @click="keepOpen({{ $minutes }})" data-test="pos-shift-reminder-snooze-{{ $minutes }}">
              {{ trans_choice(':count minute|:count minutes', $minutes, ['count' => $minutes]) }}
            </button>
          @endforeach
        </div>
      </div>
    </div>
  </div>
</div>
