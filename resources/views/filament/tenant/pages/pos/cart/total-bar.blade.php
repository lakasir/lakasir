{{-- Phone sticky total bar (the shell renders it below 840px only). Tap → full-screen cart. Owner: cart area. --}}
@if ($this->cartLines->isNotEmpty())
  @php
    $count = $this->cartCount;
  @endphp
  <div class="fixed inset-x-0 bottom-0 z-20 px-4 pb-[max(0.75rem,env(safe-area-inset-bottom))] pt-2"
    x-show="screen === 'catalog'" data-test="pos-total-bar">
    <button type="button" class="flex h-14 w-full items-center gap-3 bg-pos-primary pl-5 pr-2 text-left text-white shadow-lg"
      @click="screen = 'cart'">
      <span class="flex-1 truncate">
        <span class="font-semibold pos-num">{{ trans_choice(':count item|:count items', $count, ['count' => rtrim(rtrim(number_format($count, 2, '.', ''), '0'), '.')]) }}</span>
        <span class="mx-1 opacity-70">·</span>
        <span class="text-lg font-bold pos-num" data-test="pos-total-bar-amount">{{ price_format((float) $this->totals['amount_due']) }}</span>
      </span>
      <span class="flex h-10 w-10 items-center justify-center rounded-full border border-white/80">
        <x-filament::icon icon="heroicon-m-arrow-right" class="h-5 w-5" />
      </span>
    </button>
  </div>
@endif
