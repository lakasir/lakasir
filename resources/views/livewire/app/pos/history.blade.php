{{-- POS sales history (app.pos.history): this shift / today / a day, search by code. --}}
@php
  $tz = app(\App\Services\MobileApp\Pos\PosShift::class)->timezone();
  $ranges = array_filter([
      'shift' => $this->drawer ? __('This shift') : null,
      'today' => __('Today'),
      'date' => __('Pick a date'),
  ]);
@endphp
<div data-test="pos-history">
  <x-ui.top-bar :title="__('Sales history')" :back="route('app.pos')" />

  <x-ui.page>
    <x-ui.search-bar wire:model.live.debounce.400ms="search" :placeholder="__('Search code')" />
    <x-ui.tabs variant="segmented" wire:model.live="filters.range" :options="$ranges" />
    @if (($filters['range'] ?? null) === 'date')
      <x-ui.date-input wire:model.live="filters.date" :label="__('Date')" max="{{ now($tz)->toDateString() }}"
        data-test="pos-history-date" />
    @endif
  </x-ui.page>

  <div wire:loading.delay wire:target="search,filters"><x-ui.skeleton variant="list" :count="4" /></div>

  <div wire:loading.remove wire:target="search,filters">
    @if ($this->rows->isEmpty())
      <x-ui.empty-state icon="heroicon-o-receipt-refund"
        :title="$this->hasActiveFilters() ? __('Nothing matches your search') : __('No sales yet')">
        @if ($this->hasActiveFilters())
          <x-ui.button variant="secondary" wire:click="resetList">{{ __('Clear search') }}</x-ui.button>
        @endif
      </x-ui.empty-state>
    @else
      <x-ui.list>
        @foreach ($this->rows as $selling)
          @php
            $at = $selling->date ? \Illuminate\Support\Carbon::parse($selling->date, 'UTC')->setTimezone($tz) : null;
          @endphp
          <x-ui.list-item wire:key="pos-sale-{{ $selling->id }}" data-test="pos-sale-{{ $selling->id }}" :title="$selling->code"
            :subtitle="collect([
                $at?->format('d M H:i'),
                $selling->paymentMethod?->name,
                $selling->member?->name,
            ])->filter()->join(' · ')"
            :meta="price_format((float) $selling->grand_total_price)" icon="heroicon-o-receipt-percent"
            :href="route('app.pos.history.show', ['record' => $selling->id])">
            <x-slot:trailing>
              <x-ui.status-badge :status="$selling->paymentStatus()" :icon="false" />
            </x-slot:trailing>
          </x-ui.list-item>
        @endforeach
      </x-ui.list>
      <x-ui.infinite-scroll :has-more="$this->hasMore" />
    @endif
  </div>
</div>
