{{--
  /app/offline: what the service worker shows for an /app page it has not cached while there is no network.
  No session data here: the offline till reads the last signed-in scope and its data from the device.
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

<body class="pos min-h-dvh bg-pos-page font-sans text-pos-text antialiased"
  x-data="{ sheet: null, wide: window.matchMedia('(min-width: 840px)').matches }"
  x-init="window.matchMedia('(min-width: 840px)').addEventListener('change', e => wide = e.matches)">
  <div x-data x-init="$nextTick(() => { if ($store.appOffline) { $store.appOffline.goOffline('page') } })">
    <template x-if="!$store.appOffline">
      <div class="mx-auto max-w-md p-6 text-center" data-test="offline-page-empty">
        <h1 class="text-lg font-semibold">{{ __('You are offline') }}</h1>
        <p class="mt-2 text-sm text-pos-muted">{{ __('This device has no offline data yet. Connect once and open the cashier to download the catalog.') }}</p>
        <a href="{{ route('app.pos', absolute: false) }}" class="mt-4 inline-flex h-11 items-center bg-pos-primary px-4 text-sm font-semibold text-white">{{ __('Try again') }}</a>
      </div>
    </template>
  </div>

  @include('mobile.offline.pos', ['screen' => 'catalog'])

  @livewireScripts
</body>

</html>
