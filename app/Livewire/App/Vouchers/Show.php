<?php

namespace App\Livewire\App\Vouchers;

use App\Features\Voucher as VoucherFeature;
use App\Livewire\App\Concerns\ConfirmsDeletion;
use App\Livewire\App\Concerns\ListsRelatedSellings;
use App\Livewire\App\Screen;
use App\Livewire\App\Support\LocalDay;
use App\Models\Tenants\Selling;
use App\Models\Tenants\Voucher;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;
use Livewire\Attributes\Computed;

/**
 * @property-read Voucher $voucher
 */
class Show extends Screen
{
    use ConfirmsDeletion;
    use ListsRelatedSellings;

    protected string|array|null $permission = 'read voucher';

    protected ?string $feature = VoucherFeature::class;

    public int $recordId;

    public function mount(int $record): void
    {
        $this->recordId = $record;
        $this->voucher;
    }

    #[Computed]
    public function voucher(): Voucher
    {
        return Voucher::findOrFail($this->recordId);
    }

    /**
     * A sale keeps the voucher code it was paid with (sellings.voucher).
     */
    protected function relatedSellingsQuery(): Builder
    {
        return Selling::query()->where('voucher', $this->voucher->code);
    }

    public function typeLabel(): string
    {
        return $this->voucher->type === 'percentage' ? __('Percentage') : __('Flat');
    }

    public function nominal(): string
    {
        if ($this->voucher->type === 'percentage') {
            return rtrim(rtrim(number_format((float) $this->voucher->nominal, 2, '.', ''), '0'), '.').'%';
        }

        return price_format((float) $this->voucher->nominal);
    }

    public function date(mixed $value): string
    {
        return $value ? Carbon::parse($value)->translatedFormat('d M Y') : '—';
    }

    public function isExpired(): bool
    {
        return $this->voucher->isExpiredOn(LocalDay::today());
    }

    protected function deletableQuery(): Builder
    {
        return Voucher::query();
    }

    protected function afterDelete(Model $record): void
    {
        $this->flashToast(__('Deleted'));
        $this->redirect(route('app.vouchers.index'), navigate: true);
    }

    public function render()
    {
        return view('livewire.app.vouchers.show')->title($this->voucher->name);
    }
}
