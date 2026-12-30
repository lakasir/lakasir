<?php

namespace App\Livewire\App\Receivables;

use App\Features\Receivable as ReceivableFeature;
use App\Livewire\App\ListScreen;
use App\Models\Tenants\Member;
use App\Models\Tenants\Receivable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Livewire\Attributes\Computed;

/**
 * @extends ListScreen<Receivable>
 */
class Index extends ListScreen
{
    protected string|array|null $permission = 'read receivable';

    protected ?string $feature = ReceivableFeature::class;

    protected function query(): Builder
    {
        return Receivable::query()->with([
            'member',
            'selling',
        ])->latest('created_at')->latest('id');
    }

    protected function searchColumns(): array
    {
        return [
            'selling.code',
            'member.name',
        ];
    }

    protected function applyFilters(Builder $query, array $filters): Builder
    {
        return $query
            ->when(array_key_exists((string) ($filters['status'] ?? ''), $this->statuses()), fn (Builder $q) => $q->withPaymentStatus($filters['status']))
            ->when($filters['member_id'] ?? null, fn (Builder $q, $memberId) => $q->where('member_id', $memberId))
            ->when($filters['due_from'] ?? null, fn (Builder $q, string $date) => $q->whereDate('due_date', '>=', $date))
            ->when($filters['due_until'] ?? null, fn (Builder $q, string $date) => $q->whereDate('due_date', '<=', $date));
    }

    /**
     * @return array<string, string>
     */
    public function statuses(): array
    {
        return [
            'unpaid' => __('Unpaid'),
            'partly_paid' => __('Partly paid'),
            'paid' => __('Paid off'),
        ];
    }

    /**
     * @return array<int, string>
     */
    #[Computed]
    public function members(): array
    {
        return Member::query()->whereHas('receivables')->orderBy('name')->pluck('name', 'id')->all();
    }

    public function filterChips(): array
    {
        $filters = $this->filters;

        return array_filter([
            'member_id' => filled($filters['member_id'] ?? null) ? $this->chip(__('Member'), $this->members[$filters['member_id']] ?? null) : null,
            'due_from' => $this->dateChip(__('Due from'), $filters['due_from'] ?? null),
            'due_until' => $this->dateChip(__('Due until'), $filters['due_until'] ?? null),
        ]);
    }

    public function resetFilters(): void
    {
        $this->filters = array_filter(['status' => $this->filters['status'] ?? null]);
        $this->filtersChanged();
    }

    /**
     * @return array{total: float, rest: float, members: int}
     */
    #[Computed]
    public function stats(): array
    {
        $sums = Receivable::query()
            ->select(DB::raw('SUM(total_receivable) as total_receivable'), DB::raw('SUM(rest_receivable) as rest_receivable'))
            ->first();

        return [
            'total' => (float) ($sums->total_receivable ?? 0),
            'rest' => (float) ($sums->rest_receivable ?? 0),
            'members' => Member::query()->whereHas('receivables')->count(),
        ];
    }

    public function render()
    {
        return view('livewire.app.receivables.index')->title(__('Receivables'));
    }
}
