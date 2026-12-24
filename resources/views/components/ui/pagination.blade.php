{{--
  Prev / next for a paginator (Livewire WithPagination): <x-ui.pagination :paginator="$sellings" />
  Infinite lists use <x-ui.infinite-scroll> instead.
--}}
@props(['paginator'])
@if ($paginator->hasPages())
  <nav class="flex items-center justify-between gap-2 px-4 py-3" aria-label="{{ __('Pagination') }}">
    <x-ui.button variant="ghost" size="sm" icon="heroicon-m-chevron-left" wire:click="previousPage" :disabled="$paginator->onFirstPage()">
      {{ __('Previous') }}
    </x-ui.button>
    <span class="pos-num text-xs text-pos-muted">{{ $paginator->currentPage() }}@if (method_exists($paginator, 'lastPage')) / {{ $paginator->lastPage() }}@endif</span>
    <x-ui.button variant="ghost" size="sm" icon-trailing="heroicon-m-chevron-right" wire:click="nextPage" :disabled="!$paginator->hasMorePages()">
      {{ __('Next') }}
    </x-ui.button>
  </nav>
@endif
