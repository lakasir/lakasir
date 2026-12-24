{{--
  The camera barcode scanner sheet. Rendered once by the layout; screens never include it.
  Open: $dispatch('app-barcode-scan') (or { continuous: true } to keep scanning, e.g. POS);
  <x-ui.search-bar :scan="true"> does it. Each code: window event app-barcode-scanned { code }.
  Native BarcodeDetector, html5-qrcode fallback (resources/js/mobile/scanner.js).
--}}
<div x-data="appBarcodeScanner('barcode-scanner')" @app-barcode-scan.window="open($event.detail)"
  data-load-error="{{ __('Can\'t load the scanner. Check the connection and try again.') }}"
  data-denied-error="{{ __('Can\'t use the camera. Allow camera access in the browser settings.') }}"
  data-camera-error="{{ __('No camera found on this device.') }}">
  <x-ui.sheet name="barcode-scanner" :title="__('Scan barcode')">
    <div class="flex flex-col items-center gap-3" data-test="barcode-scanner">
      <div class="relative w-full overflow-hidden bg-black" x-show="!error">
        <video x-ref="video" class="block aspect-[4/3] w-full object-cover" x-show="!usingFallback" playsinline muted></video>
        <div x-ref="fallback" id="app-barcode-fallback" wire:ignore class="w-full" x-show="usingFallback"></div>
        <span x-show="!usingFallback && !starting"
          class="pointer-events-none absolute inset-x-8 top-1/2 h-0.5 -translate-y-1/2 bg-pos-danger/80"></span>
      </div>
      <div x-show="starting && !error" class="flex items-center gap-2 text-sm text-pos-muted">
        <x-ui.spinner class="h-5 w-5" />
        <span>{{ __('Loading...') }}</span>
      </div>
      <template x-if="error">
        <div class="flex flex-col items-center gap-3 py-8 text-center">
          <x-ui.icon name="heroicon-o-video-camera-slash" class="h-12 w-12 text-pos-muted" />
          <p class="text-sm" x-text="error"></p>
          <x-ui.button variant="secondary" @click="start()">{{ __('Try again') }}</x-ui.button>
        </div>
      </template>
      <p x-show="!error" class="text-center text-sm text-pos-muted">{{ __('Point the camera at a barcode') }}</p>
    </div>
  </x-ui.sheet>
</div>
