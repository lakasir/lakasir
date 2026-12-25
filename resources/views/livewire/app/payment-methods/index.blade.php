<div>
  <x-ui.top-bar :title="__('Payment methods')" :back="route('app.more')">
    <x-slot:actions>
      @if ($this->allows('delete payment method') && $this->canSelectRows())
        <x-ui.selection-toggle :active="$selecting" data-test="payment-methods-select" />
      @endif
    </x-slot:actions>
  </x-ui.top-bar>

  <x-ui.page>
    <x-ui.search-bar wire:model.live.debounce.400ms="search" :placeholder="__('Search')">
      <x-slot:actions>
        <x-ui.icon-button icon="heroicon-m-funnel" :label="__('Filter')" @click="sheet = 'payment-method-filters'"
          data-test="payment-method-filter" />
      </x-slot:actions>
    </x-ui.search-bar>

    <x-ui.filter-chips :chips="$this->filterChips()" />
  </x-ui.page>
  <x-ui.tabs wire:model.live="filters.trashed"
    :options="[
        '' => __('Active'),
        'with' => __('With deleted'),
        'only' => __('Only deleted'),
    ]" />

  <div wire:loading.delay wire:target="search,filters,applyFilterDraft"><x-ui.skeleton variant="list" :count="4" /></div>

  <div wire:loading.remove wire:target="search,filters,applyFilterDraft">
    @if ($this->rows->isEmpty())
      <x-ui.empty-state icon="heroicon-o-credit-card"
        :title="$this->hasActiveFilters() ? __('Nothing matches your search') : __('No payment methods yet')">
        @if ($this->hasActiveFilters())
          <x-ui.button variant="secondary" wire:click="resetList">{{ __('Clear search') }}</x-ui.button>
        @endif
      </x-ui.empty-state>
    @else
      <x-ui.list>
        @foreach ($this->rows as $method)
          <x-ui.list-item wire:key="payment-method-{{ $method->id }}" data-test="payment-method-{{ $method->id }}"
            :title="$method->name" icon="heroicon-o-credit-card"
            :subtitle="implode(' · ', $this->flags($method)) ?: '—'"
            :href="route('app.payment-methods.show', ['record' => $method->id])"
            :selectable="$selecting && ! $method->trashed()" :selected="$this->isSelected($method->id)" :value="$method->id">
            <x-slot:trailing>
              <span class="flex items-center gap-2">
                <x-ui.badge :color="$method->channel ? 'primary' : 'gray'">{{ $method->channel?->label() ?? __('Every sale') }}</x-ui.badge>
                <x-ui.badge :color="$method->transactionUsageCount() > 0 ? 'warning' : 'gray'">{{ trans_choice(':count transaction|:count transactions', $method->transactionUsageCount(), ['count' => $method->transactionUsageCount()]) }}</x-ui.badge>
                @if ($method->trashed())
                  <x-ui.badge color="danger">{{ __('Deleted') }}</x-ui.badge>
                @endif
              </span>
            </x-slot:trailing>
            @if ($this->canDeleteRow($method) || $this->canRestoreRow($method))
              <x-slot:actions>
                @if ($this->canDeleteRow($method))
                  <x-ui.icon-button icon="heroicon-m-trash" variant="danger" size="sm" :label="__('Delete')"
                    wire:click="confirmDelete({{ $method->id }}, {{ \Illuminate\Support\Js::from($method->name) }})" data-test="delete-{{ $method->id }}" />
                @endif
                @if ($this->canRestoreRow($method))
                  <x-ui.icon-button icon="heroicon-m-arrow-uturn-left" size="sm" :label="__('Restore')"
                    wire:click="restore({{ $method->id }})" data-test="restore-{{ $method->id }}" />
                @endif
              </x-slot:actions>
            @endif
          </x-ui.list-item>
        @endforeach
      </x-ui.list>
      <x-ui.infinite-scroll :has-more="$this->hasMore" />
    @endif
  </div>

  @if ($selecting)
    <x-ui.selection-bar :count="count($selected)" />
  @elseif ($this->allows('create payment method'))
    <x-ui.fab :label="__('New payment method')" :href="route('app.payment-methods.create')" />
  @endif

  <x-ui.filter-sheet name="payment-method-filters">
    @foreach ($this->flagFilters() as $flag => $label)
      <x-ui.select wire:key="payment-method-filter-{{ $flag }}" wire:model="filterDraft.{{ $flag }}" :label="$label"
        :options="$this->yesNoOptions()" :placeholder="__('All')" data-test="payment-method-filter-{{ $flag }}" />
    @endforeach
  </x-ui.filter-sheet>
</div>
