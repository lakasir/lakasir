{{--
  System / Light / Dark segmented control for the colour scheme (window.appTheme, <x-ui.theme-script>).
  Client-side only: stored in localStorage.theme, shared with the Filament panel. <x-ui.theme-switcher />
--}}
@php
  $modes = [
      'system' => [__('System'), 'heroicon-m-computer-desktop'],
      'light' => [__('Light'), 'heroicon-m-sun'],
      'dark' => [__('Dark'), 'heroicon-m-moon'],
  ];
@endphp
<div {{ $attributes->class(['flex gap-1 border border-pos-border bg-pos-fill p-1']) }}
  x-data="{ mode: window.appTheme?.get() ?? 'system' }" x-on:app-theme.window="mode = $event.detail.mode"
  role="radiogroup" aria-label="{{ __('Appearance') }}" data-test="theme-switcher">
  @foreach ($modes as $value => [$label, $icon])
    <button type="button" role="radio" :aria-checked="String(mode === @js($value))"
      @click="window.appTheme?.set(@js($value)); mode = @js($value)"
      :class="mode === @js($value) ? 'bg-pos-surface text-pos-text shadow-sm dark:bg-gray-700' : 'text-pos-muted hover:text-pos-text'"
      class="flex h-9 flex-1 items-center justify-center gap-1.5 px-2 text-sm font-medium transition-colors"
      data-test="theme-{{ $value }}">
      <x-ui.icon :name="$icon" class="h-4 w-4 shrink-0" />
      <span class="truncate">{{ $label }}</span>
    </button>
  @endforeach
</div>
