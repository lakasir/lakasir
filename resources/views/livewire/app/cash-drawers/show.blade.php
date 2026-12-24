@php
  $timezone = \App\Models\Tenants\Profile::get()->timezone ?: config('app.timezone');
  $drawer = $this->drawer;
  $tabs = ['summary' => __('Summary'), 'movements' => __('Cash in / out')];
  if ($this->canSeeSellings()) {
      $tabs['sellings'] = __('Transaction History');
  }
@endphp
<div>
  <x-ui.top-bar :title="__('Cash drawer') . ' #' . $drawer->id" :back="route('app.cash-drawers.index')" />

  <x-ui.page>
    <x-ui.status-row>
      <x-ui.status-badge :status="$drawer->closed_at ? 'closed' : 'open'" data-test="drawer-status" />
    </x-ui.status-row>

    <x-ui.tabs wire:model.live="tab" :options="$tabs" data-test="drawer-tabs" />

    @if ($tab === 'summary')
      @php
        $summary = $this->summary;
        $difference = $summary['difference'];
      @endphp
      <x-ui.card :padding="false" data-test="drawer-shift">
        <dl class="divide-y divide-pos-border">
          <x-ui.detail :label="__('Opened at')" :value="$drawer->created_at?->setTimezone($timezone)->format('d F Y H:i')" />
          <x-ui.detail :label="__('Opened by')" :value="$drawer->openedBy?->name ?? '-'" />
          <x-ui.detail :label="__('Closed at')" :value="$drawer->closed_at ? $drawer->closed_at->setTimezone($timezone)->format('d F Y H:i') : __('Still open')" />
          <x-ui.detail :label="__('Closed by')" :value="$drawer->closedBy?->name ?? '-'" />
          <x-ui.detail :label="__('Sales')" :value="number_format($summary['sales_count'])" />
        </dl>
      </x-ui.card>

      <x-ui.card :padding="false" data-test="drawer-summary">
        <dl class="divide-y divide-pos-border">
          <x-ui.detail :label="__('Opening cash')"><x-ui.money :amount="$summary['opening_cash']" /></x-ui.detail>
          <x-ui.detail :label="__('Cash sales')"><x-ui.money :amount="$summary['cash_sales']" /></x-ui.detail>
          <x-ui.detail :label="__('Cash in')"><x-ui.money :amount="$summary['cash_in']" /></x-ui.detail>
          <x-ui.detail :label="__('Cash out')"><x-ui.money :amount="$summary['cash_out']" /></x-ui.detail>
          <x-ui.detail :label="__('Expected cash')" class="font-semibold"><x-ui.money :amount="$summary['expected_cash']" data-test="drawer-expected-cash" /></x-ui.detail>
          <x-ui.detail :label="__('Counted cash')">
            @if ($summary['counted_cash'] === null)
              {{ __('Still open') }}
            @else
              <x-ui.money :amount="$summary['counted_cash']" />
            @endif
          </x-ui.detail>
          <x-ui.detail :label="__('Difference')">
            @if ($difference === null)
              -
            @else
              <x-ui.money :amount="$difference" signed data-test="drawer-difference" />
            @endif
          </x-ui.detail>
        </dl>
      </x-ui.card>

      <x-ui.detail-section :title="__('Cash in the till')" data-test="drawer-cash-methods">
        @if (empty($summary['cash_methods']))
          <x-ui.empty-state compact icon="heroicon-o-banknotes" :title="__('No cash sales in this shift.')" />
        @else
          <x-ui.list inset>
            @foreach ($summary['cash_methods'] as $i => $method)
              <x-ui.list-item wire:key="cash-method-{{ $i }}" :title="$method['name'] ?? '-'"
                :subtitle="trans_choice(':count sale|:count sales', $method['count'], ['count' => $method['count']])"
                :meta="price_format((float) $method['total'])" />
            @endforeach
          </x-ui.list>
        @endif
      </x-ui.detail-section>

      <x-ui.detail-section :title="__('Non-cash')" data-test="drawer-non-cash">
        @if (empty($summary['non_cash']))
          <x-ui.empty-state compact icon="heroicon-o-credit-card" :title="__('No non-cash sales in this shift.')" />
        @else
          <x-ui.list inset>
            @foreach ($summary['non_cash'] as $i => $method)
              <x-ui.list-item wire:key="non-cash-{{ $i }}" :title="$method['name'] ?? '-'"
                :subtitle="trans_choice(':count sale|:count sales', $method['count'], ['count' => $method['count']]) . ' · ' . __('Gross') . ' ' . price_format((float) $method['gross']) . ' · ' . __('Fee') . ' ' . price_format((float) $method['fee'])"
                :meta="price_format((float) $method['net'])" />
            @endforeach
          </x-ui.list>
        @endif
      </x-ui.detail-section>
    @elseif ($tab === 'movements')
      <x-ui.search-bar wire:model.live.debounce.400ms="movementSearch" :placeholder="__('Search reason')" />
      @if ($this->movements->isEmpty())
        <x-ui.empty-state compact icon="heroicon-o-arrows-right-left" :title="__('No cash in / out yet')" />
      @else
        <x-ui.list inset data-test="drawer-movements">
          @foreach ($this->movements as $movement)
            <x-ui.list-item wire:key="movement-{{ $movement->id }}" data-test="drawer-movement-{{ $movement->id }}"
              :title="$movement->reason"
              :subtitle="$movement->created_at?->setTimezone($timezone)->format('d M Y H:i') . ' · ' . ($movement->createdBy?->name ?? '-')"
              :meta="price_format((float) $movement->amount)">
              <x-slot:trailing>
                <x-ui.badge :color="$movement->type === \App\Enums\CashMovementType::In ? 'success' : 'danger'">{{ $movement->type->label() }}</x-ui.badge>
              </x-slot:trailing>
            </x-ui.list-item>
          @endforeach
        </x-ui.list>
      @endif
    @elseif ($tab === 'sellings' && $this->canSeeSellings())
      <x-ui.search-bar wire:model.live.debounce.400ms="sellingSearch" :placeholder="__('Search code')" />
      @php
        $sellings = $this->sellings;
        $hasMoreSellings = $sellings->count() > $sellingLimit;
      @endphp
      @if ($sellings->isEmpty())
        <x-ui.empty-state compact icon="heroicon-o-banknotes" :title="__('No sales in this shift')" />
      @else
        <x-ui.list inset data-test="drawer-sellings">
          @foreach ($sellings->take($sellingLimit) as $selling)
            <x-ui.list-item wire:key="drawer-selling-{{ $selling->id }}" data-test="drawer-selling-{{ $selling->id }}"
              :title="$selling->code"
              :subtitle="\Illuminate\Support\Carbon::parse($selling->date)->setTimezone($timezone)->format('d M Y H:i') . ' · ' . ($selling->user?->name ?? '-') . ' · ' . ($selling->paymentMethod?->name ?? '-')"
              :meta="price_format((float) $selling->grand_total_price)"
              :href="route('app.sellings.show', ['record' => $selling->id])">
              <x-slot:trailing>
                <span class="text-xs text-pos-muted">{{ __('Received') }} {{ price_format((float) $selling->payed_money - (float) $selling->money_changes) }}</span>
              </x-slot:trailing>
            </x-ui.list-item>
          @endforeach
        </x-ui.list>
        <x-ui.infinite-scroll :has-more="$hasMoreSellings" method="loadMoreSellings" />
      @endif
    @endif
  </x-ui.page>
</div>
