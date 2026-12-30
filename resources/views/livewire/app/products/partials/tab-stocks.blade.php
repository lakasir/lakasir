@php
  $rows = $this->stockHistory;
  $kindLabels = $this->stockKinds();
  $kindColors = ['manual' => 'primary', 'purchase' => 'success', 'opname' => 'warning'];
  $canOpenPurchasing = \Illuminate\Support\Facades\Route::has('app.purchasings.show') && $this->allows('read purchasing', \App\Features\Purchasing::class);
  $canOpenOpname = \Illuminate\Support\Facades\Route::has('app.stock-opnames.show') && $this->allows('read stock opname', \App\Features\StockOpname::class);
  $showsExpired = $this->enabled(\App\Features\ProductExpired::class);
  $canEdit = $this->allows('update product stock');
  $canDelete = $this->allows('delete product stock');
  $number = fn (float $value) => rtrim(rtrim(number_format($value, 2, '.', ''), '0'), '.');
@endphp
<div class="space-y-3">
  @if ($this->allows('create product stock') || ($rows->isNotEmpty() && $this->canSelectTabRows()))
    <div class="flex items-center gap-2">
      @if ($this->allows('create product stock'))
        <x-ui.button variant="secondary" class="flex-1" icon="heroicon-m-plus" wire:click="openStockSheet" data-test="stock-add">
          {{ __('Add stock') }}
        </x-ui.button>
      @endif
      @if ($rows->isNotEmpty() && $this->canSelectTabRows())
        <x-ui.selection-toggle :active="$selecting" class="ml-auto" data-test="stock-select" />
      @endif
    </div>
  @endif

  <x-ui.chip-group data-test="stock-kinds">
    @foreach ($kindLabels as $kind => $label)
      <x-ui.chip :active="$stockKind === $kind" wire:click="$set('stockKind', {{ \Illuminate\Support\Js::from($kind) }})"
        data-test="stock-kind-{{ $kind ?: 'all' }}">{{ $label }}</x-ui.chip>
    @endforeach
  </x-ui.chip-group>

  @if ($rows->isEmpty())
    <x-ui.empty-state icon="heroicon-o-circle-stack" :title="__('No stock history yet')" />
  @else
    <x-ui.list>
      @foreach ($rows->take($tabLimit) as $entry)
        @php
          $kind = $entry['kind'];
          $stock = $entry['stock'];
          $manual = $kind === 'manual';
          $qty = (float) $entry['qty'];
          $sign = $qty > 0 ? '+' : ($qty < 0 ? '−' : '±');
          $href = match (true) {
              $selecting => null,
              $kind === 'purchase' && $canOpenPurchasing => route('app.purchasings.show', ['record' => $entry['reference_id']]),
              $kind === 'opname' && $canOpenOpname => route('app.stock-opnames.show', ['record' => $entry['reference_id']]),
              default => null,
          };
          $date = $manual && $stock?->date
              ? \Illuminate\Support\Carbon::parse($stock->date)->translatedFormat('d M Y')
              : \App\Livewire\App\Purchasings\PurchasingPresenter::dateTime($entry['at']);
        @endphp
        <x-ui.list-item wire:key="stock-entry-{{ $entry['key'] }}" data-test="stock-entry-{{ $entry['key'] }}"
          :title="collect([$kindLabels[$kind], $entry['reference']])->filter()->implode(' · ')"
          :meta="($entry['pending'] ? '' : $sign) . $number(abs($qty))"
          :subtitle="collect([
              $date,
              $entry['supplier'],
              $entry['user'] ? __('By :name', ['name' => $entry['user']]) : null,
          ])->filter()->implode(' · ')"
          :href="$href"
          :wire:click="$manual && $canEdit && !$selecting ? 'openStockSheet(' . $stock->id . ')' : null"
          :selectable="$selecting && $manual" :selected="$manual && $this->isSelected($stock->id)" :value="$manual ? $stock->id : null">
          <x-slot:leading>
            <span @class([
                'flex h-10 w-10 shrink-0 items-center justify-center',
                'bg-pos-fill text-pos-muted' => $entry['pending'] || $qty == 0,
                'bg-pos-success/10 text-pos-success' => !$entry['pending'] && $qty > 0,
                'bg-pos-danger/10 text-pos-danger' => !$entry['pending'] && $qty < 0,
            ])>
              <x-ui.icon :name="$entry['pending'] ? 'heroicon-m-clock' : ($qty < 0 ? 'heroicon-m-arrow-up-tray' : 'heroicon-m-arrow-down-tray')" class="h-5 w-5" />
            </span>
          </x-slot:leading>
          <span class="mt-1 flex flex-wrap items-center gap-1.5 text-xs text-pos-muted">
            <x-ui.badge :color="$kindColors[$kind]">{{ $kindLabels[$kind] }}</x-ui.badge>
            @if ($kind === 'purchase')
              <x-ui.badge :color="\App\Livewire\App\Purchasings\PurchasingPresenter::statusColor($entry['status'])" data-test="stock-entry-status">
                {{ \App\Livewire\App\Purchasings\PurchasingPresenter::statusLabel($entry['status']) }}
              </x-ui.badge>
              @if ($entry['pending'])
                <span>{{ __('Not in stock until approved') }}</span>
              @endif
            @endif
            @if ($stock && !$entry['pending'])
              <span>{{ __('Remaining') }} {{ $number((float) $stock->stock) }}</span>
            @endif
            @if ($manual && $stock->type !== \App\Constants\StockType::in)
              <span>{{ strtoupper((string) $stock->type) }}</span>
            @endif
            @if ($kind === 'opname')
              <span>{{ __('System :system, counted :counted', ['system' => $number((float) $entry['current_stock']), 'counted' => $number((float) $entry['actual_stock'])]) }}</span>
            @endif
            @if ($stock && $showsExpired && $stock->expired)
              <span>{{ __('Expired') }} {{ \Illuminate\Support\Carbon::parse($stock->expired)->translatedFormat('d M Y') }}</span>
            @endif
            @if ($stock)
              <span class="pos-num">{{ price_format((float) $stock->currentSellingPrice()) }}</span>
              @unless ($locked)
                <span class="pos-num">{{ __('Initial price') }}: {{ price_format((float) $stock->initial_price) }}</span>
              @endunless
            @endif
          </span>
          @if ($manual && $canDelete)
            <x-slot:actions>
              <x-ui.icon-button icon="heroicon-m-trash" variant="danger" size="sm" :label="__('Delete')"
                wire:click="confirmDeleteStock({{ $stock->id }})" data-test="stock-delete-{{ $stock->id }}" />
            </x-slot:actions>
          @endif
        </x-ui.list-item>
      @endforeach
    </x-ui.list>
    <x-ui.infinite-scroll :has-more="$rows->count() > $tabLimit" method="loadMoreTab" />
  @endif
  @if ($selecting)
    <x-ui.selection-bar class="!px-0" :count="count($selected)" />
  @endif
</div>
