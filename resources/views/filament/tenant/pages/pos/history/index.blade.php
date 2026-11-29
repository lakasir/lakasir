{{--
  Sales history + receipt detail, full screen when screen === 'history'. Owner: history area (BrowsesHistory).

  Phone: the list, or the selected sale's receipt with a back arrow. Tablet (pos:): list left, receipt right.
  Filters: This shift (only when a cash drawer is open), Today, Pick a date, Only my sales.
  Infinite scroll: a sentinel with x-intersect calls $wire.loadMoreHistory().
--}}
@php
  use App\Filament\Tenant\Pages\POS;
  use Illuminate\Support\Carbon;

  $historyTz = POS::historyTimezone();
  $historyToday = Carbon::now($historyTz);
  $historyData = $this->historyList;
  $historyItems = $historyData['items'];
  $historyDrawerOpen = (bool) $this->historyDrawer;
  $historySale = $this->historySelected;
  $historyHasSelection = $historySelectedId !== null;
  $historyChip = fn(bool $on) => $on
      ? 'border-pos-primary bg-pos-primary-soft text-pos-primary'
      : 'border-transparent bg-pos-fill text-pos-text hover:text-pos-primary';
@endphp
<div class="flex h-full min-h-0 flex-col" data-test="pos-history" x-data="{
    paper: '80mm',
    usb: false,
    init() {
        try { this.paper = localStorage.getItem('pos.paperWidth') === '58mm' ? '58mm' : '80mm' } catch (e) {}
        this.applyPaper();
        try {
            this.usb = !!window.posDirectPrinter?.();
        } catch (e) {}
    },
    setPaper(w) {
        this.paper = w;
        try { localStorage.setItem('pos.paperWidth', w) } catch (e) {}
        this.applyPaper();
    },
    applyPaper() {
        document.getElementById('pos-print-area')?.style.setProperty('--pos-paper-width', this.paper);
    },
    pickDate() {
        const input = this.$refs.historyDate;
        try { input.showPicker(); } catch (e) { input.focus(); input.click(); }
    },
}">

  {{-- Top bar --}}
  <div class="flex h-14 shrink-0 items-center gap-2 border-b border-pos-border bg-pos-surface px-4">
    @if ($historyHasSelection)
      {{-- Phone: back from the receipt to the list. Tablet: back to the catalog. --}}
      <button type="button" class="-ml-1 p-1 text-pos-muted hover:text-pos-text pos:hidden"
        wire:click="selectHistorySale(null)" aria-label="{{ __('Back') }}" data-test="history-detail-back">
        <x-filament::icon icon="heroicon-m-arrow-left" class="h-5 w-5" />
      </button>
    @endif
    <button type="button" @class(['-ml-1 p-1 text-pos-muted hover:text-pos-text', 'hidden pos:block' => $historyHasSelection])
      @click="screen = 'catalog'; $wire.closeHistory()" aria-label="{{ __('Back') }}" data-test="history-back">
      <x-filament::icon icon="heroicon-m-arrow-left" class="h-5 w-5" />
    </button>
    <h2 class="min-w-0 flex-1 truncate text-base font-semibold">
      @if ($historyHasSelection && $historySale)
        <span class="pos:hidden">{{ $historySale->code }}</span>
        <span class="hidden pos:inline">{{ __('Sales history') }}</span>
      @else
        {{ __('Sales history') }}
      @endif
    </h2>
  </div>

  <div class="flex min-h-0 flex-1">
    {{-- List column --}}
    <section @class([
        'min-h-0 w-full flex-col pos:w-[420px] pos:shrink-0 pos:border-r pos:border-pos-border',
        'hidden pos:flex' => $historyHasSelection,
        'flex' => !$historyHasSelection,
    ]) data-test="history-list-column">

      {{-- Filter chips --}}
      <div class="flex shrink-0 gap-2 overflow-x-auto pos:flex-wrap border-b border-pos-border bg-pos-surface px-4 py-2 [scrollbar-width:none]">
        @if ($historyDrawerOpen)
          <button type="button" wire:click="setHistoryRange('shift')" data-test="history-range-shift"
            @class(['h-9 shrink-0 whitespace-nowrap rounded-full border px-4 text-sm font-semibold', $historyChip($historyRange === 'shift')])>
            {{ __('This shift') }}
          </button>
        @endif
        <button type="button" wire:click="setHistoryRange('today')" data-test="history-range-today"
          @class(['h-9 shrink-0 whitespace-nowrap rounded-full border px-4 text-sm font-semibold', $historyChip($historyRange === 'today')])>
          {{ __('Today') }}
        </button>
        <span class="relative shrink-0">
          <button type="button" @click="pickDate()" data-test="history-range-date"
            @class(['flex h-9 items-center gap-1.5 whitespace-nowrap rounded-full border px-4 text-sm font-semibold', $historyChip($historyRange === 'date')])>
            <x-filament::icon icon="heroicon-m-calendar" class="h-4 w-4" />
            {{ $historyRange === 'date' && $historyDate
                ? Carbon::createFromFormat('Y-m-d', $historyDate)->translatedFormat('d M Y')
                : __('Pick a date') }}
          </button>
          <input type="date" x-ref="historyDate" tabindex="-1" aria-hidden="true"
            class="pointer-events-none absolute inset-0 h-full w-full opacity-0" value="{{ $historyDate }}"
            max="{{ $historyToday->format('Y-m-d') }}"
            @change="$event.target.value && $wire.setHistoryRange('date', $event.target.value)" />
        </span>
        <button type="button" wire:click="toggleHistoryOnlyMine" data-test="history-only-mine"
          aria-pressed="{{ $historyOnlyMine ? 'true' : 'false' }}"
          @class(['flex h-9 shrink-0 items-center gap-1.5 whitespace-nowrap rounded-full border px-4 text-sm font-semibold', $historyChip($historyOnlyMine)])>
          <x-filament::icon :icon="$historyOnlyMine ? 'heroicon-m-check' : 'heroicon-m-user'" class="h-4 w-4" />
          {{ __('Only my sales') }}
        </button>
      </div>

      {{-- List --}}
      <div class="relative min-h-0 flex-1 overflow-y-auto bg-pos-surface">
        <div wire:loading.delay.flex wire:target="openHistory,setHistoryRange,toggleHistoryOnlyMine"
          class="absolute inset-0 z-10 hidden items-start justify-center bg-gray-500/10 pt-16">
          <x-filament::loading-indicator class="h-6 w-6 text-pos-primary" />
        </div>

        @if (!$historyOpen)
          <div class="flex justify-center py-16" data-test="history-loading">
            <x-filament::loading-indicator class="h-6 w-6 text-pos-primary" />
          </div>
        @elseif ($historyData['error'])
          <div class="flex flex-col items-center gap-3 px-6 py-16 text-center" data-test="history-error">
            <x-filament::icon icon="heroicon-o-cloud" class="h-10 w-10 text-pos-muted" />
            <p class="text-pos-muted">{{ __("Couldn't load sales") }}</p>
            <button type="button" wire:click="$refresh" class="h-11 border border-pos-border px-4 font-semibold">
              {{ __('Try again') }}
            </button>
          </div>
        @elseif ($historyItems->isEmpty())
          <div class="flex flex-col items-center gap-3 px-6 py-16 text-center" data-test="history-empty">
            <x-filament::icon icon="heroicon-o-receipt-percent" class="h-10 w-10 text-pos-muted" />
            <p class="text-pos-muted">{{ __('No sales yet') }}</p>
          </div>
        @else
          <ul class="divide-y divide-pos-border" data-test="history-list">
            @foreach ($historyItems as $sale)
              @php
                $saleAt = $sale->date ? Carbon::parse($sale->date, 'UTC')->setTimezone($historyTz) : null;
                $saleTime = $saleAt
                    ? ($saleAt->isSameDay($historyToday) ? $saleAt->format('H:i') : $saleAt->translatedFormat('d M, H:i'))
                    : '';
                $isSelected = $sale->id === $historySelectedId;
              @endphp
              <li wire:key="history-sale-{{ $sale->id }}">
                <button type="button" wire:click="selectHistorySale({{ $sale->id }})"
                  data-test="history-sale-{{ $sale->id }}" @class([
                      'flex w-full items-center gap-3 px-4 py-3 text-left',
                      'bg-pos-primary-soft' => $isSelected,
                      'hover:bg-pos-fill' => !$isSelected,
                  ])>
                  <span @class([
                      'flex h-10 w-10 shrink-0 items-center justify-center rounded-full bg-pos-fill',
                      'text-pos-primary' => $isSelected,
                      'text-pos-muted' => !$isSelected,
                  ])>
                    <x-filament::icon icon="heroicon-o-receipt-percent" class="h-5 w-5" />
                  </span>
                  <span class="min-w-0 flex-1">
                    <span class="block truncate font-bold">{{ $sale->code }}</span>
                    <span class="block truncate text-sm text-pos-muted">
                      {{ collect([$saleTime, $sale->paymentMethod?->name, $sale->member?->name])->filter()->join(' · ') }}
                    </span>
                  </span>
                  <span class="pos-num shrink-0 font-bold">{{ price_format((float) $sale->grand_total_price) }}</span>
                </button>
              </li>
            @endforeach
          </ul>

          @if ($historyData['hasMore'])
            <div wire:key="history-more-{{ $historyPage }}" x-intersect="$wire.loadMoreHistory()"
              class="flex justify-center py-4" data-test="history-more">
              <x-filament::loading-indicator class="h-5 w-5 text-pos-muted" />
            </div>
          @endif
        @endif
      </div>
    </section>

    {{-- Receipt column --}}
    <section @class([
        'relative min-h-0 flex-1 flex-col bg-pos-page',
        'flex' => $historyHasSelection,
        'hidden pos:flex' => !$historyHasSelection,
    ]) data-test="history-receipt-column">
      <div wire:loading.delay.flex wire:target="selectHistorySale"
        class="absolute inset-0 z-10 hidden items-center justify-center bg-gray-500/10">
        <x-filament::loading-indicator class="h-6 w-6 text-pos-primary" />
      </div>

      @if (!$historyHasSelection)
        <div class="flex flex-1 items-center justify-center px-6 text-center text-pos-muted"
          data-test="history-no-selection">
          {{ __('Choose a sale to see its receipt') }}
        </div>
      @elseif (!$historySale)
        <div class="flex flex-1 flex-col items-center justify-center gap-3 px-6 text-center"
          data-test="history-receipt-error">
          <p class="text-pos-muted">{{ __("Couldn't load the receipt") }}</p>
          <button type="button" wire:click="$refresh" class="h-11 border border-pos-border px-4 font-semibold">
            {{ __('Try again') }}
          </button>
        </div>
      @else
        <div class="min-h-0 flex-1 overflow-y-auto px-4 py-5" wire:key="history-receipt-{{ $historySale->id }}">
          <div class="mx-auto w-full bg-white p-4 text-black shadow-md"
            :class="paper === '58mm' ? 'max-w-[280px]' : 'max-w-[384px]'">
            @include('filament.tenant.pages.pos.receipt.receipt', ['selling' => $historySale])
          </div>
        </div>

        <div class="shrink-0 border-t border-pos-border bg-pos-surface px-4 py-3">
          <div class="mb-3 flex items-center gap-2 text-sm">
            <span class="text-pos-muted">{{ __('Paper width') }}</span>
            @foreach (['58mm', '80mm'] as $w)
              <button type="button" @click="setPaper(@js($w))" data-test="history-paper-{{ $w }}"
                class="h-8 rounded-full border px-3 font-semibold"
                :class="paper === @js($w) ? 'border-pos-primary bg-pos-primary-soft text-pos-primary' :
                    'border-pos-border text-pos-text'">
                {{ $w }}
              </button>
            @endforeach
          </div>
          <div class="flex gap-3">
            {{-- Reprint goes to the USB or Bluetooth printer when one is set (window.posPrint); this one always uses the browser. --}}
            <button type="button" x-cloak x-show="usb" wire:click="printReceipt({{ $historySale->id }})"
              class="flex h-11 flex-1 items-center justify-center gap-2 border border-pos-border px-4 font-semibold"
              data-test="history-browser-print">
              <x-filament::icon icon="heroicon-m-globe-alt" class="h-5 w-5" />
              {{ __('Print with browser') }}
            </button>
            <button type="button" @click="posPrint('receipt', {{ $historySale->id }})" wire:loading.attr="disabled"
              wire:target="printReceipt"
              class="flex h-11 flex-1 items-center justify-center gap-2 bg-pos-primary px-4 font-semibold text-white disabled:opacity-50"
              data-test="history-reprint">
              <x-filament::icon icon="heroicon-m-printer" class="h-5 w-5" />
              {{ __('Reprint') }}
            </button>
          </div>
        </div>
      @endif
    </section>
  </div>
</div>
