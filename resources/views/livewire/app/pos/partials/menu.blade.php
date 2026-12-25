{{--
  POS menu sheet: history, shift actions, printer setting, the sales of this device. Shared by the catalog and the cart.
  Pages that need the server are disabled while the cashier is offline (pos.js, appPos: online). Cash in / out works
  offline and follows the open shift of the local snapshot (the page may be served from the service worker cache).
--}}
@php
  $posShift = app(\App\Services\MobileApp\Pos\PosShift::class);
  $drawer = $posShift->openDrawer();
  $user = auth()->user();
@endphp
<x-ui.sheet name="pos-menu" :title="__('Menu')">
  <p class="text-xs text-pos-muted">{{ __('Signed in as :name', ['name' => $user?->name ?: $user?->email]) }}</p>
  @if ($drawer)
    <p class="text-xs text-pos-muted" data-test="pos-shift-opened">{{ $posShift->openedLabel($drawer) }}</p>
  @endif
  <p x-show="!online" class="mt-1 text-xs text-pos-danger">{{ __('Pages that need a connection are disabled.') }}</p>
  <x-ui.list>
    <x-ui.list-item icon="heroicon-o-cloud-arrow-up" :title="__('Unsent')" @click="sheet = 'pos-outbox'"
      bind-subtitle="ready ? t(':count unsent', { count: s.unsent }) : ''" data-test="pos-menu-outbox" />
    <x-ui.list-item icon="heroicon-o-clock" :title="__('Sales history')" :href="route('app.pos.history')"
      x-bind:class="!online && 'pointer-events-none opacity-50'" />
    @if ($posShift->enabled() && $this->allows('movement cash drawer'))
      <template x-if="ready && !!s.shift.id">
        <x-ui.list-item icon="heroicon-o-arrows-right-left" :title="__('Cash in / out')" :href="route('app.shift.movement')"
          data-test="pos-menu-movement" />
      </template>
    @endif
    @if ($drawer && $this->allows('close cash drawer'))
      <x-ui.list-item icon="heroicon-o-document-chart-bar" :title="__('Shift report')"
        :href="route('app.shift.report', ['record' => $drawer->id])" x-bind:class="!online && 'pointer-events-none opacity-50'" />
      <x-ui.list-item icon="heroicon-o-lock-closed" :title="__('Close shift')" :href="route('app.shift.close')"
        x-bind:class="!online && 'pointer-events-none opacity-50'" data-test="pos-menu-close-shift" />
    @endif
    @if (\Illuminate\Support\Facades\Route::has('app.settings.printer') && $this->allows('access printer'))
      <x-ui.list-item icon="heroicon-o-printer" :title="__('Printer setting')" :href="route('app.settings.printer')"
        x-bind:class="!online && 'pointer-events-none opacity-50'" />
    @else
      <x-ui.list-item icon="heroicon-o-printer" :title="__('Printer setting')" :href="url('/member/printer')" :navigate="false"
        x-bind:class="!online && 'pointer-events-none opacity-50'" />
    @endif
  </x-ui.list>
</x-ui.sheet>
