{{--
  /app/offline: what the service worker shows for an /app page it has not cached while there is no network.
  No session data here. The cashier itself works offline from its cached pages (/app/pos…); this page links there
  and shows how many sales of this device wait to be sent (resources/js/mobile/offline, standalone config).
--}}
<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" class="app-offline-mode">

<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
  <x-ui.theme-script />
  <link rel="icon" href="{{ url('favicon.ico') }}">
  <link rel="manifest" href="{{ route('app.offline.manifest', absolute: false) }}">
  <title>{{ __('Offline cashier') }} · {{ config('app.name', 'Lakasir') }}</title>
  <style>[x-cloak] { display: none !important; }</style>
  @vite(['resources/css/mobile.css', 'resources/js/mobile.js'])
  @livewireStyles
</head>

<body class="pos min-h-dvh bg-pos-page font-sans text-pos-text antialiased" x-data="{ sheet: null }">
  <div class="mx-auto max-w-md p-6 text-center" data-test="offline-page" data-app-offline-page>
    <h1 class="text-lg font-semibold">{{ __('You are offline') }}</h1>
    <p class="mt-2 text-sm text-pos-muted">{{ __('This page needs a connection. The cashier keeps working on this device.') }}</p>
    <p class="mt-2 text-sm text-pos-muted" x-cloak x-show="$store.appOffline && $store.appOffline.unsent > 0"
      x-text="$store.appOffline ? $store.appOffline.t(':count unsent', { count: $store.appOffline.unsent }) : ''"></p>
    <a href="{{ route('app.pos', absolute: false) }}" class="mt-4 inline-flex h-11 items-center bg-pos-primary px-4 text-sm font-semibold text-white"
      data-test="offline-page-cashier">{{ __('Open the cashier') }}</a>
  </div>

  @livewireScripts
</body>

</html>
