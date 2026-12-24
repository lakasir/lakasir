{{--
  Offline support in the <head> of the mobile layout: the /app manifest, and on signed-in pages
  window.lakasirOffline (OfflineConfig) for resources/js/mobile/offline, which registers /app/sw.js.
  While the offline till is on, the layout's "you are offline" bar is hidden (the till has its own).
--}}
<link rel="manifest" href="{{ route('app.offline.manifest', absolute: false) }}">
<link rel="apple-touch-icon" href="{{ asset('images/icons/icon-192x192.png') }}">
<style>html.app-offline-mode [wire\:offline] { display: none !important; }</style>
@auth
  <script>window.lakasirOffline = @js(app(\App\Services\MobileApp\Offline\OfflineConfig::class)->toArray());</script>
@endauth
