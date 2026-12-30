{{--
  Mobile app shell (/app). Every Livewire screen extending App\Livewire\App\Screen renders in here.

  Persisted across wire:navigate (@persist): the top bar, the bottom nav / tablet side rail, the toast host.
  Per page: the content, the sheets the page declares, the confirm sheet host.

  Top bar: the page sets title / back / actions with <x-ui.top-bar> (title and back are read from it,
  actions are teleported into #app-topbar-actions).
  Window events: app-toast {message, type}, app-open-sheet {name}, app-close-sheet,
  app-confirm {component, method, params, title, message, confirmLabel, danger}, app-topbar {title, back}.
  Alpine root scope (any element in a page): sheet (open sheet name or null), wide (>= 840px).
--}}
@props(['title' => null])
@php
  $primaryNav = \App\Livewire\App\Support\Menu::primary();
  $company = \App\Models\Company::getCurrent();
  $profile = auth()->check() ? \App\Models\Tenants\Profile::get() : null;
  $canSwitchShop = auth()->user() instanceof \App\Models\Tenants\User
      && Route::has('app.shops.switch')
      && auth()->user()->companies()->count() > 1;
@endphp
<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">

<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
  <meta name="csrf-token" content="{{ csrf_token() }}">
  <x-ui.theme-script />
  <meta name="mobile-web-app-capable" content="yes">
  <meta name="apple-mobile-web-app-capable" content="yes">
  <meta name="apple-mobile-web-app-status-bar-style" content="default">
  <link rel="icon" href="{{ url('favicon.ico') }}">
  <title>{{ $title ? $title . ' · ' : '' }}{{ config('app.name', 'Lakasir') }}</title>
  <style>[x-cloak] { display: none !important; }</style>
  @include('mobile.offline.head')
  @vite(['resources/css/mobile.css', 'resources/js/mobile.js'])
  @livewireStyles
</head>

<body class="pos min-h-dvh bg-pos-page font-sans text-pos-text antialiased"
  x-data="{ sheet: null, wide: window.matchMedia('(min-width: 840px)').matches }"
  x-init="window.matchMedia('(min-width: 840px)').addEventListener('change', e => wide = e.matches)"
  @app-open-sheet.window="sheet = $event.detail.name" @app-close-sheet.window="sheet = null"
  x-on:livewire:navigating.document="sheet = null">

  @persist('app-topbar')
    <header
      class="fixed inset-x-0 top-0 z-30 border-b border-pos-border bg-pos-surface pt-safe-top pos:pl-[var(--app-rail-width)]"
      x-data="{
          title: '',
          back: null,
          read() {
              const el = document.querySelector('[data-app-topbar]');
              this.title = el?.dataset.title || '';
              this.back = window.appBackUrl ? window.appBackUrl(el?.dataset.back || null) : (el?.dataset.back || null);
          },
      }" x-init="read()" x-on:livewire:navigated.document="read()"
      x-on:livewire:navigating.document="$refs.actions.replaceChildren()"
      @app-topbar.window="title = $event.detail.title ?? title; back = window.appBackUrl ? window.appBackUrl($event.detail.back ?? null) : ($event.detail.back ?? null)"
      data-app-chrome data-test="app-topbar">
      <div class="mx-auto flex h-[var(--app-topbar-height)] max-w-5xl items-center gap-1 px-2 pos:max-w-7xl pos:px-4" data-app-topbar-inner>
        <a x-cloak x-show="back" :href="back" wire:navigate
          class="flex h-10 w-10 shrink-0 items-center justify-center text-pos-muted hover:text-pos-text"
          aria-label="{{ __('Back') }}" data-test="app-topbar-back">
          {{ svg('heroicon-m-arrow-left', 'h-5 w-5') }}
        </a>
        <div class="min-w-0 flex-1 px-2" :class="back ? '' : 'pl-2'">
          <h1 class="truncate text-base font-semibold leading-tight" x-text="title" data-test="app-topbar-title"></h1>
          @if ($company && $canSwitchShop)
            <a href="{{ route('app.shops.switch') }}" wire:navigate x-show="!back"
              class="flex max-w-full items-center gap-0.5 text-xs text-pos-muted hover:text-pos-primary"
              aria-label="{{ __('Switch shop') }}" data-test="app-topbar-shop">
              <span class="truncate">{{ $company->name }}</span>
              {{ svg('heroicon-m-chevron-up-down', 'h-3.5 w-3.5 shrink-0') }}
            </a>
          @elseif ($company)
            <p class="truncate text-xs text-pos-muted" x-show="!back">{{ $company->name }}</p>
          @endif
        </div>
        @if (Route::has('app.pos'))
          <a href="{{ route('app.pos') }}#offline-outbox" x-cloak x-show="text !== ''" x-text="text"
            x-data="{
                get store() { return $store.appOffline },
                get text() {
                    const s = this.store;
                    if (!s) return '';
                    if (!s.online) return s.t('Offline') + (s.unsent > 0 ? ' · ' + s.unsent : '');
                    if (s.unsent > 0) return s.t(':count unsent', { count: s.unsent });
                    return s.reviews.length > 0 ? s.t(':count to check', { count: s.reviews.length }) : '';
                },
            }"
            :title="store?.syncing ? store.t('Sending…') : text"
            :class="store && (!store.online || store.attention > 0) ? 'bg-pos-danger' : 'bg-pos-warning'"
            @click="if (document.querySelector('[data-app-pos]')) { $event.preventDefault(); window.dispatchEvent(new CustomEvent('app-pos-outbox')) }"
            class="inline-flex shrink-0 items-center gap-1 whitespace-nowrap px-2 py-0.5 text-xs font-semibold text-white"
            data-app-offline-badge data-test="app-offline-badge"></a>
        @endif
        <div id="app-topbar-actions" x-ref="actions" class="flex shrink-0 items-center gap-1"></div>
      </div>
    </header>
  @endpersist
  <div class="h-[calc(var(--app-topbar-height)+env(safe-area-inset-top))] print:hidden" aria-hidden="true"></div>

  <div class="pos:pl-[var(--app-rail-width)] print:!pl-0">
    <main id="app-main"
      class="mx-auto w-full max-w-5xl pb-[calc(var(--app-nav-height)+env(safe-area-inset-bottom)+1rem)] pos:max-w-7xl pos:pb-8 print:!pb-0">
      {{ $slot }}
    </main>
  </div>

  @persist('app-nav')
    <x-ui.bottom-nav :items="$primaryNav" />
    <x-ui.side-rail :items="$primaryNav" />
  @endpersist

  @persist('app-toasts')
    <div x-data="{
        toasts: [],
        anchor: null,
        timer: null,
        push(detail) {
            const d = Array.isArray(detail) ? detail[0] : detail;
            if (!d || !d.message) return;
            const id = Date.now() + Math.random();
            this.toasts.push({ id, message: d.message, type: d.type || 'success' });
            this.track();
            setTimeout(() => this.toasts = this.toasts.filter(t => t.id !== id), d.type === 'danger' ? 6000 : 3500);
        },
        track() {
            if (!window.appDialogAnchor) return;
            this.anchor = window.appDialogAnchor();
            clearInterval(this.timer);
            this.timer = setInterval(() => {
                if (this.toasts.length === 0) { clearInterval(this.timer); this.anchor = null; return; }
                this.anchor = window.appDialogAnchor();
            }, 200);
        },
    }" @app-toast.window="push($event.detail)"
      :style="anchor ? `top: ${anchor.top}px; left: ${anchor.left}px; width: ${anchor.width}px; right: auto; bottom: auto; flex-direction: column; align-items: center; padding: 0` : ''"
      class="app-toasts pointer-events-none fixed inset-x-0 top-[calc(var(--app-topbar-height)+env(safe-area-inset-top)+0.5rem)] z-50 flex flex-col items-center gap-2 px-4 pos:bottom-6 pos:left-auto pos:right-6 pos:top-auto pos:flex-col-reverse pos:w-96 pos:items-end pos:px-0"
      aria-live="polite" data-app-chrome data-test="app-toasts">
      <template x-for="t in toasts" :key="t.id">
        <div class="pointer-events-auto flex w-full max-w-sm items-start gap-2 px-4 py-3 text-sm text-white shadow-lg"
          :class="{
              'bg-pos-success': t.type === 'success',
              'bg-pos-danger': t.type === 'danger',
              'bg-gray-800 dark:bg-gray-700': t.type !== 'success' && t.type !== 'danger'
          }"
          @click="toasts = toasts.filter(x => x.id !== t.id)" role="status">
          <span class="flex-1" x-text="t.message"></span>
        </div>
      </template>
    </div>
  @endpersist

  <x-ui.confirm-host />
  <x-ui.barcode-scanner />

  @if (session()->has('app-toast'))
    <div x-data x-init="setTimeout(() => $dispatch('app-toast', @js(session('app-toast'))), 50)" hidden></div>
  @endif

  <div wire:offline data-app-chrome
    class="fixed inset-x-0 bottom-[calc(var(--app-nav-height)+env(safe-area-inset-bottom))] z-50 bg-pos-danger px-4 py-2 text-center text-sm text-white pos:bottom-0">
    {{ __('You are offline. Changes will not be saved until the connection is back.') }}
  </div>

  <script>
    window.lakasirCurrency = @js(\App\Models\Tenants\Setting::get('currency', 'IDR'));
    window.lakasirLocale = @js($profile?->locale ?? app()->getLocale());
  </script>
  @livewireScripts
</body>

</html>
