{{--
  <x-ui.list-item :title="$p->name" :subtitle="$p->category?->name" :meta="price_format($p->selling_price)"
    :href="route('app.products.edit', $p)" :image="$p->hero_image" wire:key="product-{{ $p->id }}" />
  Props: title, subtitle, meta (right, top), trailing (slot or text, right, bottom), href (wire:navigate),
  image / icon / avatar=true (initial), chevron (default: when href), navigate=false for a full page load. Slots: leading, trailing, default (extra lines).
  wire:click and other attributes go on the row.
  Selection: selectable + selected + value render a checkbox as the leading visual and turn the row into a
  toggle calling toggleSelected(value) (href, chevron and the actions slot are ignored while selectable).
  Slot actions: buttons beside the row, outside the link/button (e.g. <x-ui.icon-button>), never trigger the row.
  Alpine rows (local-first cashier): bind-title / bind-subtitle / bind-meta are Alpine expressions shown with x-text.
  Slot below: extra controls under the row, inside the same <li> (the cart's quantity buttons).
--}}
@props([
    'title' => null,
    'bindTitle' => null,
    'bindSubtitle' => null,
    'bindMeta' => null,
    'subtitle' => null,
    'meta' => null,
    'href' => null,
    'image' => null,
    'icon' => null,
    'avatar' => false,
    'chevron' => null,
    'navigate' => true,
    'selectable' => false,
    'selected' => false,
    'value' => null,
])
@php
  $selectable = (bool) $selectable;
  $href = $selectable ? null : $href;
  $chevron = $selectable ? false : $chevron ?? (bool) $href;
  $rowAttributes = $attributes->except(['wire:key', 'data-test']);
  if ($selectable && $value !== null) {
      $rowAttributes = $rowAttributes->except(['wire:click', '@click', 'x-on:click'])->merge(['wire:click' => 'toggleSelected(' . \Illuminate\Support\Js::from($value) . ')']);
  }
  $clickable = $selectable || $href || filled($rowAttributes->get('wire:click')) || filled($rowAttributes->get('@click')) || filled($rowAttributes->get('x-on:click'));
  $tag = $href ? 'a' : ($clickable ? 'button' : 'div');
  $hasActions = !$selectable && isset($actions) && $actions->isNotEmpty();
@endphp
<li {{ $attributes->only(['wire:key', 'data-test'])->class(['flex items-center' => $hasActions]) }}>
  <{{ $tag }} @if ($href) href="{{ $href }}" @if ($navigate) wire:navigate @endif @endif @if ($tag === 'button') type="button" @endif
    @if ($selectable) role="checkbox" aria-checked="{{ $selected ? 'true' : 'false' }}" @endif
    {{ $rowAttributes->class([
        'flex w-full min-w-0 items-center gap-3 px-4 py-3 text-left',
        'flex-1 pr-2' => $hasActions,
        'hover:bg-pos-fill active:bg-pos-fill' => $clickable,
        'bg-pos-fill' => $selectable && $selected,
    ]) }}>
    @if ($selectable)
      <span @class([
          'flex h-6 w-6 shrink-0 items-center justify-center border-2',
          'border-pos-primary bg-pos-primary text-white' => $selected,
          'border-pos-input-border bg-pos-surface' => !$selected,
      ]) data-test="list-item-checkbox">
        @if ($selected)
          <x-ui.icon name="heroicon-m-check" class="h-4 w-4" />
        @endif
      </span>
    @elseif (isset($leading))
      {{ $leading }}
    @elseif ($image || $avatar)
      <x-ui.avatar :src="$image" :name="$title" />
    @elseif ($icon)
      <span class="flex h-10 w-10 shrink-0 items-center justify-center bg-pos-fill text-pos-muted">
        <x-ui.icon :name="$icon" class="h-5 w-5" />
      </span>
    @endif
    <span class="min-w-0 flex-1">
      <span class="flex items-baseline gap-2">
        @if ($bindTitle)
          <span class="min-w-0 flex-1 truncate text-sm font-semibold" x-text="{{ $bindTitle }}"></span>
        @else
          <span class="min-w-0 flex-1 truncate text-sm font-semibold">{{ $title }}</span>
        @endif
        @if ($bindMeta)
          <span class="pos-num shrink-0 text-sm font-semibold" x-text="{{ $bindMeta }}"></span>
        @elseif ($meta !== null)
          <span class="pos-num shrink-0 text-sm font-semibold">{{ $meta }}</span>
        @endif
      </span>
      @if ($subtitle !== null || $bindSubtitle || isset($trailing))
        <span class="mt-0.5 flex items-center gap-2">
          @if ($bindSubtitle)
            <span class="min-w-0 flex-1 truncate text-xs text-pos-muted" x-text="{{ $bindSubtitle }}"></span>
          @else
            <span class="min-w-0 flex-1 truncate text-xs text-pos-muted">{{ $subtitle }}</span>
          @endif
          @isset($trailing)
            <span class="max-w-[55%] shrink-0 truncate text-xs">{{ $trailing }}</span>
          @endisset
        </span>
      @endif
      {{ $slot }}
    </span>
    @if ($chevron)
      <x-ui.icon name="heroicon-m-chevron-right" class="h-5 w-5 shrink-0 text-pos-muted" />
    @endif
  </{{ $tag }}>
  @if ($hasActions)
    <div {{ $actions->attributes->class(['flex shrink-0 items-center gap-1 pr-2']) }}>
      {{ $actions }}
    </div>
  @endif
  @isset($below)
    <div {{ $below->attributes }}>{{ $below }}</div>
  @endisset
</li>
