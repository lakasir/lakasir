{{--
  Bottom action bar for forms and details. On phones it is fixed above the bottom nav
  (a spacer keeps the last content visible); from the pos: breakpoint it sits in the flow.
  <x-ui.action-bar> <x-ui.button type="submit" block loading>Save</x-ui.button> </x-ui.action-bar>
  docked: from 840px the footer of a flex column (the POS pane): no margin, top border only.
--}}
@props(['docked' => false])
<div class="h-[4.5rem] pos:hidden" aria-hidden="true"></div>
<div
  {{ $attributes->class([
      'fixed inset-x-0 bottom-[calc(var(--app-nav-height)+env(safe-area-inset-bottom))] z-20 border-t border-pos-border bg-pos-surface px-4 py-3 pos:static pos:px-4',
      'pos:mt-6 pos:border' => !$docked,
      'pos:shrink-0' => $docked,
  ]) }}>
  <div class="mx-auto flex w-full max-w-5xl gap-2">
    {{ $slot }}
  </div>
</div>
