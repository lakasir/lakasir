{{--
  Sets the persisted top bar for this page. Put it first in the page view.
  <x-ui.top-bar :title="__('Products')" :back="route('app.more')">
    <x-slot:actions><x-ui.icon-button icon="heroicon-m-plus" :label="__('New')" :href="route('app.products.create')" /></x-slot:actions>
  </x-ui.top-bar>
  title, back (URL, optional). actions: buttons teleported into the bar (wire:click works).
  inline: render the bar in place (a panel header, e.g. the POS pane) instead of setting the app top bar;
  back-click: Livewire expression for the back arrow (wire:click) instead of a back URL;
  close-click: Livewire expression for a close (×) button at the end (a dialog header).
  bind-title / close-action (inline only): Alpine title expression and Alpine click for the close button.
--}}
@props([
    'title',
    'back' => null,
    'inline' => false,
    'backClick' => null,
    'closeClick' => null,
    'bindTitle' => null,
    'closeAction' => null,
])
@if ($inline)
  <div {{ $attributes->class(['flex h-14 shrink-0 items-center gap-1 border-b border-pos-border bg-pos-surface px-2']) }} data-app-dialog-header>
    @if ($backClick)
      <button type="button" wire:click="{{ $backClick }}" class="flex h-10 w-10 shrink-0 items-center justify-center text-pos-muted hover:text-pos-text"
        aria-label="{{ __('Back') }}" data-test="inline-bar-back">
        <x-ui.icon name="heroicon-m-arrow-left" class="h-5 w-5" />
      </button>
    @elseif ($back)
      <a href="{{ $back }}" wire:navigate class="flex h-10 w-10 shrink-0 items-center justify-center text-pos-muted hover:text-pos-text"
        aria-label="{{ __('Back') }}" data-test="inline-bar-back">
        <x-ui.icon name="heroicon-m-arrow-left" class="h-5 w-5" />
      </a>
    @endif
    @if ($bindTitle)
      <h2 @class(['min-w-0 flex-1 truncate text-base font-semibold', 'pl-2' => !$back && !$backClick]) x-text="{{ $bindTitle }}">{{ $title }}</h2>
    @else
      <h2 @class(['min-w-0 flex-1 truncate text-base font-semibold', 'pl-2' => !$back && !$backClick])>{{ $title }}</h2>
    @endif
    @isset($actions)
      <div class="flex shrink-0 items-center gap-1">{{ $actions }}</div>
    @endisset
    @if ($closeAction)
      <button type="button" @click="{{ $closeAction }}" class="flex h-10 w-10 shrink-0 items-center justify-center text-pos-muted hover:text-pos-text"
        aria-label="{{ __('Close') }}" data-test="inline-bar-close">
        <x-ui.icon name="heroicon-m-x-mark" class="h-5 w-5" />
      </button>
    @elseif ($closeClick)
      <button type="button" wire:click="{{ $closeClick }}" class="flex h-10 w-10 shrink-0 items-center justify-center text-pos-muted hover:text-pos-text"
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
