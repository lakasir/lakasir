@php
  $labels = [
      'app' => ['path' => '/app', 'title' => __('Mobile app')],
      'member' => ['path' => '/member', 'title' => __('Admin panel')],
  ];
@endphp
<div data-test="onboard">
  <h1 class="text-2xl font-semibold">{{ __('Choose your interface') }}</h1>
  <p class="mt-1 text-sm text-pos-muted">
    {{ __('Pick where you want to start. You can change it any time before signing in.') }}
  </p>

  <input type="hidden" data-test="interface-mode" value="{{ $mode }}">

  <div class="mt-6 space-y-3 pos:grid pos:grid-cols-2 pos:gap-3 pos:space-y-0" role="radiogroup"
    aria-label="{{ __('Choose your interface') }}">
    @foreach ($options as $value => $option)
      <button type="button" wire:click="choose(@js($value))" role="radio"
        aria-checked="{{ $mode === $value ? 'true' : 'false' }}"
        class="block w-full border bg-pos-surface p-4 text-left transition-colors focus:outline-none focus-visible:ring-2 focus-visible:ring-pos-primary {{ $mode === $value ? 'border-pos-primary' : 'border-pos-border hover:border-pos-input-border' }}"
        data-test="interface-{{ $value }}">
        <div class="flex items-start justify-between gap-3">
          <div class="min-w-0">
            <p class="text-sm font-semibold">{{ $option['label'] }}</p>
            <p class="mt-0.5 text-xs text-pos-muted">{{ $option['description'] }}</p>
          </div>
          <span
            class="mt-0.5 flex h-5 w-5 shrink-0 items-center justify-center border {{ $mode === $value ? 'border-pos-primary bg-pos-primary text-white' : 'border-pos-input-border text-transparent' }}"
            aria-hidden="true">
            <x-ui.icon name="heroicon-m-check" class="h-3.5 w-3.5" />
          </span>
        </div>

        <div class="mt-4 flex items-center justify-between gap-2 border-b border-pos-border pb-2">
          <span class="font-mono text-[11px] font-semibold text-pos-primary">{{ $labels[$value]['path'] }}</span>
          <span class="text-[11px] text-pos-muted">{{ $labels[$value]['title'] }}</span>
        </div>

        <div class="mt-3 flex h-44 items-center justify-center overflow-hidden bg-pos-page p-3" aria-hidden="true">
          @if ($value === 'app')
            <div class="flex h-full w-[88px] flex-col border border-pos-border bg-pos-surface">
              <div class="flex items-center gap-1 border-b border-pos-border px-2 py-1.5">
                <span class="h-1 w-1 rounded-full bg-pos-primary"></span>
                <span class="h-1 flex-1 bg-pos-border"></span>
              </div>
              <div class="flex-1 space-y-1.5 p-1.5">
                <div class="bg-pos-primary p-1.5">
                  <span class="block h-1 w-8 bg-white/60"></span>
                  <span class="mt-1 block h-2 w-12 bg-white"></span>
                </div>
                <div class="grid grid-cols-2 gap-1">
                  @foreach ([0, 1] as $cell)
                    <div class="border border-pos-border p-1">
                      <span class="block h-1 w-4 bg-pos-border"></span>
                      <span class="mt-1 block h-1.5 w-6 bg-pos-text/70"></span>
                    </div>
                  @endforeach
                </div>
                <div class="space-y-1 border border-pos-border p-1">
                  @foreach (['w-5', 'w-3.5', 'w-6'] as $width)
                    <div class="flex items-center gap-1">
                      <span class="h-2 w-2 bg-pos-fill"></span>
                      <span class="h-1 bg-pos-border {{ $width }}"></span>
                    </div>
                  @endforeach
                </div>
              </div>
              <div class="flex items-center justify-around border-t border-pos-border py-1.5">
                @foreach ([true, false, false, false] as $active)
                  <span class="h-1.5 w-1.5 rounded-full {{ $active ? 'bg-pos-primary' : 'bg-pos-border' }}"></span>
                @endforeach
              </div>
            </div>
          @else
            <div class="flex h-full w-full max-w-[220px] flex-col border border-pos-border bg-pos-surface">
              <div class="flex items-center gap-1 border-b border-pos-border px-2 py-1.5">
                @foreach ([true, false, false] as $active)
                  <span class="h-1 w-1 rounded-full {{ $active ? 'bg-pos-primary' : 'bg-pos-border' }}"></span>
                @endforeach
                <span class="ml-1 h-1 flex-1 bg-pos-fill"></span>
              </div>
              <div class="flex min-h-0 flex-1">
                <div class="w-10 shrink-0 space-y-1 border-r border-pos-border bg-pos-fill p-1.5">
                  <span class="block h-1.5 w-full bg-pos-primary"></span>
                  @foreach ([1, 1, 1, 1] as $line)
                    <span class="block h-1 w-4/5 bg-pos-border"></span>
                  @endforeach
                </div>
                <div class="flex min-w-0 flex-1 flex-col">
                  <div class="flex items-center justify-between border-b border-pos-border px-2 py-1.5">
                    <span class="h-1 w-10 bg-pos-text/60"></span>
                    <span class="h-2 w-2 rounded-full bg-pos-border"></span>
                  </div>
                  <div class="flex-1 space-y-1.5 p-1.5">
                    <div class="grid grid-cols-3 gap-1">
                      @foreach ([0, 1, 2] as $cell)
                        <div class="border border-pos-border p-1">
                          <span class="block h-1 w-4 bg-pos-border"></span>
                          <span class="mt-1 block h-1.5 w-6 bg-pos-text/70"></span>
                        </div>
                      @endforeach
                    </div>
                    <div class="border border-pos-border">
                      <div class="grid grid-cols-3 gap-1 border-b border-pos-border bg-pos-fill px-1 py-1">
                        @foreach ([0, 1, 2] as $cell)
                          <span class="h-1 bg-pos-border"></span>
                        @endforeach
                      </div>
                      @foreach ([0, 1] as $row)
                        <div class="grid grid-cols-3 gap-1 px-1 py-1">
                          <span class="h-1 bg-pos-text/40"></span>
                          <span class="h-1 bg-pos-border"></span>
                          <span class="h-1 bg-pos-border"></span>
                        </div>
                      @endforeach
                    </div>
                  </div>
                </div>
              </div>
            </div>
          @endif
        </div>
      </button>
    @endforeach
    <x-ui.checkbox wire:model="remember" :label="__('Remember my preferences')" />
  </div>

  <x-ui.button type="button" size="lg" block class="mt-6" wire:click="proceed" loading="proceed"
    data-test="interface-continue">
    {{ __('Continue') }}
  </x-ui.button>

  <p class="mt-3 text-center text-xs text-pos-muted">
    {{ __('Your choice is remembered on this device. Tick “Remember my preferences” to save it to your account.') }}
  </p>
</div>
