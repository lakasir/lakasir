{{-- POS menu sheet: history, shift actions, printer setting. Shared by the catalog and the cart. --}}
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
  <x-ui.list>
    <x-ui.list-item icon="heroicon-o-clock" :title="__('Sales history')" :href="route('app.pos.history')" />
    @if ($drawer && $this->allows('movement cash drawer'))
      <x-ui.list-item icon="heroicon-o-arrows-right-left" :title="__('Cash in / out')" :href="route('app.shift.movement')"
        data-test="pos-menu-movement" />
    @endif
    @if ($drawer && $this->allows('close cash drawer'))
      <x-ui.list-item icon="heroicon-o-document-chart-bar" :title="__('Shift report')"
        :href="route('app.shift.report', ['record' => $drawer->id])" />
      <x-ui.list-item icon="heroicon-o-lock-closed" :title="__('Close shift')" :href="route('app.shift.close')"
        data-test="pos-menu-close-shift" />
    @endif
    @if (\Illuminate\Support\Facades\Route::has('app.settings.printer') && $this->allows('access printer'))
      <x-ui.list-item icon="heroicon-o-printer" :title="__('Printer setting')" :href="route('app.settings.printer')" />
    @else
      <x-ui.list-item icon="heroicon-o-printer" :title="__('Printer setting')" :href="url('/member/printer')" :navigate="false" />
    @endif
  </x-ui.list>
</x-ui.sheet>
