{{-- Horizontally scrolling row of chips: <x-ui.chip-group> <x-ui.chip .../> ... </x-ui.chip-group> --}}
<div {{ $attributes->class(['app-scroll-x -mx-4 flex gap-2 overflow-x-auto px-4 pos:-mx-6 pos:px-6']) }}>
  {{ $slot }}
</div>
