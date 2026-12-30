@php
  $revenue = $this->revenue;
  $salesToday = $this->salesToday;
  $discountToday = $this->discountToday;
  $trend = $revenue['trend'] ?? null;
  $trendWord = ['up' => __('increase'), 'down' => __('decrease'), 'flat' => __('sideway')][$trend] ?? null;
  $editRoute = \Illuminate\Support\Facades\Route::has('app.products.edit');
@endphp
<div>
  <x-ui.top-bar :title="__('Dashboard')" />

  <x-ui.page>
    @if (\Illuminate\Support\Facades\Route::has('app.pos') && $this->allows('create selling', \App\Features\PosV2::class))
      <x-ui.button :href="route('app.pos')" size="lg" block icon="heroicon-m-bolt" data-test="dashboard-pos">
        {{ __('New sale') }}
      </x-ui.button>
    @endif

    @if ($revenue || $salesToday !== null)
      <section class="grid grid-cols-2 gap-3 pos:grid-cols-4" data-test="dashboard-stats">
        @if ($revenue)
          <x-ui.stat class="col-span-2" :label="__('Today total revenue')" :value="price_format($revenue['today'])"
            :description="$revenue['percentage'] . '% ' . $trendWord" :trend="$trend" data-test="stat-revenue">
            @php
              $max = max($revenue['today'], $revenue['yesterday'], 1);
            @endphp
            <div class="mt-3 flex h-10 items-end gap-2" aria-hidden="true">
              <div class="flex-1 bg-pos-fill" style="height: {{ max(4, round($revenue['yesterday'] / $max * 100)) }}%"></div>
              <div class="flex-1 bg-pos-primary" style="height: {{ max(4, round($revenue['today'] / $max * 100)) }}%"></div>
            </div>
            <div class="mt-1 flex justify-between text-[11px] text-pos-muted">
              <span>{{ __('Yesterday') }}</span><span>{{ __('Today') }}</span>
            </div>
          </x-ui.stat>
          <x-ui.stat class="col-span-2" :label="__('Unpaid credit sales today (with tax)')" :value="price_format($this->unpaidToday)"
            data-test="stat-unpaid" />
        @endif
        @if ($salesToday !== null)
          <x-ui.stat :label="__('Sales today')" :value="number_format($salesToday)" data-test="stat-sales" />
          <x-ui.stat :label="__('Discount today')" :value="price_format($discountToday)" data-test="stat-discount" />
        @endif
      </section>
    @endif

    <div class="space-y-4 pos:grid pos:grid-cols-2 pos:items-start pos:gap-4 pos:space-y-0">
      @if ($this->bestSelling !== null)
        <section class="space-y-2" data-test="dashboard-best-selling">
          <x-ui.section-header :title="__('Todays best selling product')" />
          @if ($this->bestSelling->isEmpty())
            <x-ui.card>
              <p class="text-center text-sm text-pos-muted">{{ __('No sales yet today.') }}</p>
            </x-ui.card>
          @else
            <x-ui.list>
              @foreach ($this->bestSelling as $i => $line)
                <x-ui.list-item wire:key="best-{{ $line->product_id }}" :title="$line->product?->name ?? __('Deleted product')"
                  :image="$line->product?->hero_image" :meta="(float) $line->total_qty + 0"
                  :subtitle="'#' . ($i + 1)" />
              @endforeach
            </x-ui.list>
          @endif
        </section>
      @endif

      <section class="space-y-2" data-test="dashboard-expiring">
        <x-ui.section-header :title="__('Expired product')" />
        @if ($this->expiring->isEmpty())
          <x-ui.card>
            <p class="text-center text-sm text-pos-muted">{{ __('No product is about to expire.') }}</p>
          </x-ui.card>
        @else
          <x-ui.list>
            @foreach ($this->expiring as $product)
              @php
                $expired = $product->expired_stock?->expired;
              @endphp
              <x-ui.list-item wire:key="expiring-{{ $product->id }}" :title="$product->name" :image="$product->hero_image"
                :subtitle="$expired ? __('Expires :date', ['date' => \Illuminate\Support\Carbon::parse($expired)->translatedFormat('d M Y')]) : null"
                :href="$editRoute ? route('app.products.edit', ['record' => $product->id]) : null">
                @if ($expired && \Illuminate\Support\Carbon::parse($expired)->toDateString() < \App\Livewire\App\Support\LocalDay::today())
                  <x-slot:trailing><x-ui.badge color="danger">{{ __('Expired') }}</x-ui.badge></x-slot:trailing>
                @endif
              </x-ui.list-item>
            @endforeach
          </x-ui.list>
        @endif
      </section>
    </div>
  </x-ui.page>
</div>
