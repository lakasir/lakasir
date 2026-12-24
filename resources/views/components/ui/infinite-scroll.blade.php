{{--
  Put after a list: calls loadMore() when it scrolls into view (WithInfiniteList / ListScreen).
  <x-ui.infinite-scroll :has-more="$this->hasMore" />
  method: another Livewire method instead of loadMore. A "Load more" button is the fallback.
--}}
@props(['hasMore' => false, 'method' => 'loadMore'])
@if ($hasMore)
  <div x-data x-intersect.margin.300px="$wire.{{ $method }}()" class="flex justify-center py-4"
    data-test="infinite-scroll">
    <span wire:loading wire:target="{{ $method }}" class="text-pos-muted"><x-ui.spinner class="h-5 w-5" /></span>
    <button type="button" wire:loading.remove wire:target="{{ $method }}" wire:click="{{ $method }}"
      class="px-4 py-2 text-sm font-medium text-pos-primary">{{ __('Load more') }}</button>
  </div>
@endif
