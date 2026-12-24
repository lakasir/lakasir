{{--
  Phone bottom navigation (hidden at 840px+, the side rail takes over). Rendered by the layout inside @persist.
  items: Menu::primary() → [{ route, label, icon, url, exact }]
--}}
@props(['items' => []])
<nav
  class="fixed inset-x-0 bottom-0 z-30 border-t border-pos-border bg-pos-surface pb-safe-bottom pos:hidden"
  aria-label="{{ __('Main') }}" data-app-chrome data-test="app-bottom-nav">
  <div class="mx-auto flex h-[var(--app-nav-height)] max-w-lg items-stretch">
    @foreach ($items as $item)
      <a href="{{ $item['url'] }}" wire:navigate
        @if ($item['exact']) wire:current.exact="!text-pos-primary" @else wire:current="!text-pos-primary" @endif
        class="flex flex-1 flex-col items-center justify-center gap-1 text-[11px] font-medium text-pos-muted"
        data-test="nav-{{ $item['route'] }}">
        <x-ui.icon :name="$item['icon']" class="h-6 w-6" />
        <span class="truncate">{{ $item['label'] }}</span>
      </a>
    @endforeach
  </div>
</nav>
