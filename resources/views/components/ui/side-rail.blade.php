{{-- Tablet (840px+) navigation rail: Home + the bottom-nav items. Rendered by the layout inside @persist. --}}
@props(['items' => []])
<nav
  class="fixed inset-y-0 left-0 z-30 hidden w-[var(--app-rail-width)] flex-col items-stretch gap-1 border-r border-pos-border bg-pos-surface px-2 pb-4 pt-[calc(env(safe-area-inset-top)+0.75rem)] pos:flex"
  aria-label="{{ __('Main') }}" data-app-chrome data-test="app-side-rail">
  <a href="{{ route('app.dashboard') }}" wire:navigate class="mb-3 flex justify-center" aria-label="{{ __('Dashboard') }}">
    <img src="{{ asset('assets/logo/image.png') }}" alt="" class="h-9 w-9 object-contain">
  </a>
  @foreach ([['route' => 'app.dashboard', 'label' => __('Home'), 'icon' => 'heroicon-o-home', 'url' => route('app.dashboard'), 'exact' => true], ...$items] as $item)
    <a href="{{ $item['url'] }}" wire:navigate
      @if ($item['exact']) wire:current.exact="!bg-pos-primary-soft !text-pos-primary" @else wire:current="!bg-pos-primary-soft !text-pos-primary" @endif
      class="flex flex-col items-center gap-1 px-1 py-2.5 text-[11px] font-medium text-pos-muted hover:bg-pos-fill">
      <x-ui.icon :name="$item['icon']" class="h-6 w-6" />
      <span class="w-full truncate text-center">{{ $item['label'] }}</span>
    </a>
  @endforeach
</nav>
