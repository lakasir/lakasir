{{--
  Sets the persisted top bar for this page. Put it first in the page view.
  <x-ui.top-bar :title="__('Products')" :back="route('app.more')">
    <x-slot:actions><x-ui.icon-button icon="heroicon-m-plus" :label="__('New')" :href="route('app.products.create')" /></x-slot:actions>
  </x-ui.top-bar>
  title, back (URL, optional). actions: buttons teleported into the bar (wire:click works).
  inline: render the bar in place (a panel header, e.g. the POS pane) instead of setting the app top bar.
  bind-title / close-action (inline only): Alpine title expression and Alpine click for a close (×) button.
--}}
@props([
    'title',
    'back' => null,
    'inline' => false,
    'bindTitle' => null,
    'closeAction' => null,
])
@if ($inline)
  <div {{ $attributes->class(['flex h-14 shrink-0 items-center gap-1 border-b border-pos-border bg-pos-surface px-2']) }} data-app-dialog-header>
    @if ($bindTitle)
      <h2 class="min-w-0 flex-1 truncate pl-2 text-base font-semibold" x-text="{{ $bindTitle }}">{{ $title }}</h2>
    @else
      <h2 class="min-w-0 flex-1 truncate pl-2 text-base font-semibold">{{ $title }}</h2>
    @endif
    @isset($actions)
      <div class="flex shrink-0 items-center gap-1">{{ $actions }}</div>
    @endisset
    @if ($closeAction)
      <button type="button" @click="{{ $closeAction }}" class="flex h-10 w-10 shrink-0 items-center justify-center text-pos-muted hover:text-pos-text"
        aria-label="{{ __('Close') }}" data-test="inline-bar-close">
        <x-ui.icon name="heroicon-m-x-mark" class="h-5 w-5" />
      </button>
    @endif
  </div>
@else
  <div data-app-topbar data-title="{{ $title }}" @if ($back) data-back="{{ $back }}" @endif hidden
    x-data x-init="$dispatch('app-topbar', { title: @js($title), back: @js($back) })"></div>
  @isset($actions)
    @teleport('#app-topbar-actions')
      <div class="flex items-center gap-1" data-test="app-topbar-actions">{{ $actions }}</div>
    @endteleport
  @endisset
@endif
