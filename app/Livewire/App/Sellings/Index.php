<?php

namespace App\Livewire\App\Sellings;

use App\Enums\SalesChannel;
use App\Features\TotalRevenueInSellingTable;
use App\Livewire\App\ListScreen;
use App\Models\Tenants\Member;
use App\Models\Tenants\PaymentMethod;
use App\Models\Tenants\Profile;
use App\Models\Tenants\Selling;
use App\Models\Tenants\User;
use App\Services\MobileApp\TodayOverview;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Livewire\Attributes\Computed;

/**
 * Filament SellingResource list (ListSellings): paid sales, newest first,
 * searchable by code, cashier and customer number, filtered by cashier, date
 * window, sales channel, member and payment method, with the SellingOverview
 * stats on top.
 *
 * @extends ListScreen<Selling>
 */
class Index extends ListScreen
{
    protected string|array|null $permission = 'read selling';

    protected function query(): Builder
    {
        return Selling::query()
            ->isPaid()
            ->with([
                'user:id,name,email',
                'member:id,name',
            ])
            ->latest('created_at')
            ->latest('id');
    }

    protected function searchColumns(): array
    {
        return [
            'code',
            'customer_number',
            'user.name',
            'user.email',
        ];
    }

    protected function applyFilters(Builder $query, array $filters): Builder
    {
        $timezone = Profile::get()->timezone ?? config('app.timezone');
        $start = filled($filters['start_date'] ?? null) ? Carbon::parse($filters['start_date'], $timezone)->startOfDay()->setTimezone('UTC') : null;
        $end = filled($filters['end_date'] ?? null) ? Carbon::parse($filters['end_date'], $timezone)->startOfDay()->addDay()->setTimezone('UTC') : null;

        return $query
            ->when($filters['user_id'] ?? null, fn (Builder $q, $userId) => $q->where('user_id', $userId))
            ->when($filters['channel'] ?? null, fn (Builder $q, string $channel) => $q->where('channel', $channel))
            ->when($filters['member_id'] ?? null, fn (Builder $q, $memberId) => $q->where('member_id', $memberId))
            ->when($filters['payment_method_id'] ?? null, fn (Builder $q, $methodId) => $q->where('payment_method_id', $methodId))
            ->when($start, fn (Builder $q) => $q->where('date', '>=', $start))
            ->when($end, fn (Builder $q) => $q->where('date', '<', $end));
    }

    /**
     * @return array<int, string>
     */
    #[Computed]
    public function cashiers(): array
    {
        return User::query()
            ->get([
                'id',
                'name',
                'email',
            ])
            ->mapWithKeys(fn (User $user) => [$user->id => $user->cashier_name])
            ->all();
    }

    /**
     * @return array<string, string>
     */
    public function channels(): array
    {
        return SalesChannel::options();
    }

    /**
     * @return array<int, string>
     */
    #[Computed]
    public function members(): array
    {
        return Member::query()->orderBy('name')->pluck('name', 'id')->all();
    }

    /**
     * @return array<int, string>
     */
    #[Computed]
    public function paymentMethods(): array
    {
        return PaymentMethod::query()->orderBy('name')->pluck('name', 'id')->all();
    }

    public function filterChips(): array
    {
        $filters = $this->filters;

        return array_filter([
            'user_id' => filled($filters['user_id'] ?? null) ? $this->chip(__('Cashier'), $this->cashiers[$filters['user_id']] ?? null) : null,
            'start_date' => $this->dateChip(__('From'), $filters['start_date'] ?? null),
            'end_date' => $this->dateChip(__('Until'), $filters['end_date'] ?? null),
            'channel' => filled($filters['channel'] ?? null) ? $this->chip(__('Channel'), $this->channels()[$filters['channel']] ?? null) : null,
            'member_id' => filled($filters['member_id'] ?? null) ? $this->chip(__('Member'), $this->members[$filters['member_id']] ?? null) : null,
            'payment_method_id' => filled($filters['payment_method_id'] ?? null) ? $this->chip(__('Payment method'), $this->paymentMethods[$filters['payment_method_id']] ?? null) : null,
        ]);
    }

    #[Computed]
    public function totalRevenue(): ?float
    {
        if (! feature(TotalRevenueInSellingTable::class)) {
            return null;
        }

        $query = $this->applyFilters($this->applySearch(Selling::query()->isPaid(), trim($this->search)), $this->filters);

        return (float) $query->sum(DB::raw('COALESCE(total_price, 0) - COALESCE(total_discount_per_item, 0) - COALESCE(discount_price, 0)'));
    }

    #[Computed]
    public function overview(): array
    {
        $overview = app(TodayOverview::class);

        return [
            'revenue' => $overview->revenue(),
            'sales' => $overview->salesToday(),
            'discount' => $overview->discountToday(),
        ];
    }

    public function render()
    {
        return view('livewire.app.sellings.index')->title(__('Selling History'));
    }
}
