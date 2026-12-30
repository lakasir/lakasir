<?php

namespace App\Livewire\App\Members;

use App\Features\Member as MemberFeature;
use App\Livewire\App\Concerns\ConfirmsDeletion;
use App\Livewire\App\Screen;
use App\Livewire\App\Support\LocalDay;
use App\Models\Tenants\Member;
use App\Models\Tenants\Selling;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Route;
use Livewire\Attributes\Computed;

/**
 * @property-read Member $member
 */
class Show extends Screen
{
    use ConfirmsDeletion;

    protected string|array|null $permission = 'read member';

    protected ?string $feature = MemberFeature::class;

    public int $recordId;

    public string $sellingSearch = '';

    public int $sellingLimit = 15;

    public function mount(int $record): void
    {
        $this->recordId = $record;
        $this->member;
    }

    #[Computed]
    public function member(): Member
    {
        return Member::findOrFail($this->recordId);
    }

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

        return $this->member->sellings()
            ->with([
                'user',
                'paymentMethod',
                'receivable',
            ])
            ->when($term !== '', fn (Builder $query) => $query->where('code', 'like', "%{$term}%"))
            ->orderByDesc('date')
            ->orderByDesc('id')
            ->limit($this->sellingLimit + 1)
            ->get();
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

    protected function sellingSubtitle(Selling $selling): string
    {
        $date = $selling->date ? Carbon::parse($selling->date)->timezone(LocalDay::timezone())->translatedFormat('d M Y H:i') : null;

        return collect([
            $date,
            $selling->user?->name,
            $selling->paymentMethod?->name ?? '-',
        ])->filter()->implode(' · ');
    }

    public function joinedDate(): string
    {
        return $this->member->joined_date ? Carbon::parse($this->member->joined_date)->translatedFormat('d M Y') : '—';
    }

    protected function deletableQuery(): Builder
    {
        return Member::query();
    }

    protected function afterDelete(Model $record): void
    {
        $this->flashToast(__('Deleted'));
        $this->redirect(route('app.members.index'), navigate: true);
    }

    public function render()
    {
        return view('livewire.app.members.show')->title($this->member->name);
    }
}
