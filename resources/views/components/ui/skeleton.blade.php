{{--
  Loading placeholders. <x-ui.skeleton variant="list" :count="5" />  variant: list | card
  Typical: <div wire:loading.delay wire:target="search"><x-ui.skeleton variant="list" /></div>
--}}
@props(['variant' => 'list', 'count' => 3])
<div {{ $attributes->class(['animate-pulse']) }} aria-hidden="true">
  @for ($i = 0; $i < $count; $i++)
    @if ($variant === 'list')
      <div class="flex items-center gap-3 border-b border-pos-border bg-pos-surface px-4 py-3">
        <div class="h-12 w-12 bg-pos-fill"></div>
        <div class="flex-1 space-y-2">
          <div class="h-3 w-2/3 bg-pos-fill"></div>
          <div class="h-3 w-1/3 bg-pos-fill"></div>
        </div>
      </div>
    @else
      <div class="mb-3 h-28 border border-pos-border bg-pos-fill"></div>
    @endif
  @endfor
</div>
