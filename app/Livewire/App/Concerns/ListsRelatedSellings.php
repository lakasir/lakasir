<?php

namespace App\Livewire\App\Concerns;

use App\Livewire\App\Support\LocalDay;
use App\Models\Tenants\Selling;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Livewire\Attributes\Computed;

/**
 * A searchable "load more" list of the sales tied to the record on a detail
 * screen (a voucher, a payment method), with a count / total / discount summary.
 * The screen implements relatedSellingsQuery() and includes the
 * `livewire.app.partials.related-sellings` view. Hidden without `read selling`.
 */
trait ListsRelatedSellings
{
    public string $sellingSearch = '';

    public int $sellingLimit = 15;

    /**
     * @return Builder<Selling>
     */
    abstract protected function relatedSellingsQuery(): Builder;

    public function canSeeSellings(): bool
    {
        return $this->allows('read selling');
    }

    #[Computed]
    public function sellingRows(): Collection
    {
        if (! $this->canSeeSellings()) {
            return collect();
        }

        $term = trim($this->sellingSearch);

        return $this->relatedSellingsQuery()
            ->with([
                'user',
                'member',
                'paymentMethod',
                'receivable',
            ])
            ->when($term !== '', fn (Builder $query) => $query->where('code', 'like', "%{$term}%"))
            ->orderByDesc('date')
            ->orderByDesc('id')
            ->limit($this->sellingLimit + 1)
            ->get();
    }

    /**
     * @return array{count: int, total: float, discount: float}
     */
    #[Computed]
    public function sellingSummary(): array
    {
        if (! $this->canSeeSellings()) {
            return [
                'count' => 0,
                'total' => 0.0,
                'discount' => 0.0,
            ];
        }

        $row = $this->relatedSellingsQuery()
            ->toBase()
            ->select([
                DB::raw('count(*) as aggregate_count'),
                DB::raw('sum(coalesce(total_price, 0) - coalesce(total_discount_per_item, 0) - coalesce(discount_price, 0)) as aggregate_total'),
                DB::raw('sum(coalesce(discount_price, 0)) as aggregate_discount'),
            ])
            ->first();

        return [
            'count' => (int) ($row->aggregate_count ?? 0),
            'total' => (float) ($row->aggregate_total ?? 0),
            'discount' => (float) ($row->aggregate_discount ?? 0),
        ];
    }

    public function updatedSellingSearch(): void
    {
        $this->sellingLimit = 15;
        unset($this->sellingRows);
    }

    public function loadMoreSellings(): void
    {
        $this->sellingLimit += 15;
        unset($this->sellingRows);
    }

    public function sellingUrl(int $id): ?string
    {
        return Route::has('app.sellings.show') ? route('app.sellings.show', ['record' => $id]) : null;
    }

    protected function sellingSubtitle(Selling $selling, bool $withDiscount = false): string
    {
        $date = $selling->date ? Carbon::parse($selling->date)->timezone(LocalDay::timezone())->translatedFormat('d M Y H:i') : null;
        $discount = $withDiscount && (float) $selling->discount_price > 0 ? __('Discount').' '.price_format((float) $selling->discount_price) : null;

        return collect([
            $date,
            $selling->user?->name,
            $selling->member?->name,
            $discount,
        ])->filter()->implode(' · ');
    }
}
