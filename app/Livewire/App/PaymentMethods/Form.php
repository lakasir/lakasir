<?php

namespace App\Livewire\App\PaymentMethods;

use App\Enums\SalesChannel;
use App\Features\PaymentMethod as PaymentMethodFeature;
use App\Livewire\App\Concerns\ConfirmsDeletion;
use App\Livewire\App\FormScreen;
use App\Models\Tenants\PaymentMethod;
use DomainException;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Livewire\WithFileUploads;

/**
 * @extends FormScreen<PaymentMethod>
 */
class Form extends FormScreen
{
    /** @use ConfirmsDeletion<PaymentMethod> */
    use ConfirmsDeletion;

    use WithFileUploads;

    protected ?string $feature = PaymentMethodFeature::class;

    public $qrisImage = null;

    protected function model(): string
    {
        return PaymentMethod::class;
    }

    protected function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:255'],
            'channel' => ['nullable', Rule::in(array_keys($this->channels()))],
            'is_cash' => ['boolean'],
            'is_debit' => ['boolean'],
            'is_credit' => ['boolean'],
            'is_wallet' => ['boolean'],
            'is_qris' => ['boolean'],
        ];
    }

    protected function labels(): array
    {
        return [
            'name' => __('Name'),
            'channel' => __('Sales channel'),
            'is_cash' => __('Cash'),
            'is_debit' => __('Debit'),
            'is_credit' => __('Credit'),
            'is_wallet' => __('Wallet'),
            'is_qris' => 'QRIS',
        ];
    }

    protected function defaults(): array
    {
        return [
            'name' => null,
            'channel' => null,
            'is_cash' => false,
            'is_debit' => false,
            'is_credit' => false,
            'is_wallet' => false,
            'is_qris' => false,
        ];
    }

    protected function fillFrom(Model $record): array
    {
        $data = parent::fillFrom($record);
        $data['channel'] = $record->channel?->value;

        foreach ([
            'is_cash',
            'is_debit',
            'is_credit',
            'is_wallet',
            'is_qris',
        ] as $flag) {
            $data[$flag] = (bool) $record->{$flag};
        }

        return $data;
    }

    /**
     * @return array<string, string>
     */
    public function channels(): array
    {
        return collect(SalesChannel::cases())
            ->filter(fn (SalesChannel $case): bool => $case->isDelivery())
            ->mapWithKeys(fn (SalesChannel $case): array => [$case->value => $case->label()])
            ->all();
    }

    public function updatedFormIsCash($value): void
    {
        if ($value) {
            $this->form['is_qris'] = false;
        }
    }

    public function updatedFormIsQris($value): void
    {
        if ($value) {
            $this->form['is_cash'] = false;
        }
    }

    public function save(): void
    {
        $this->validate([
            'qrisImage' => [
                ! empty($this->form['is_qris']) && ! $this->record?->qris_image ? 'required' : 'nullable',
                'image',
                'max:4096',
            ],
        ], [], ['qrisImage' => __('QRIS image')]);

        parent::save();
    }

    protected function persist(array $data, ?Model $record): Model
    {
        $data['channel'] = filled($data['channel'] ?? null) ? $data['channel'] : null;

        if ($data['is_qris'] && $this->qrisImage) {
            $data['qris_image'] = $this->qrisImage->store('qris', config('filesystems.upload_disk'));
        }

        try {
            return parent::persist($data, $record);
        } catch (ValidationException $e) {
            throw ValidationException::withMessages(['form.is_cash' => $e->getMessage()]);
        }
    }

    protected function redirectTo(Model $record): string
    {
        return route('app.payment-methods.index');
    }

    protected function deletableQuery(): Builder
    {
        return PaymentMethod::query();
    }

    public function canDeleteRecord(): bool
    {
        return $this->record instanceof PaymentMethod && $this->record->canBeDeleted() && $this->allows('delete payment method');
    }

    /**
     * @param  PaymentMethod  $record
     */
    protected function performDelete(Model $record): void
    {
        if (! $record->canBeDeleted()) {
            throw new DomainException(__('This payment method is used by transactions or is the last one, so it cannot be deleted.'));
        }

        $record->delete();
    }

    protected function afterDelete(Model $record): void
    {
        $this->flashToast(__('Deleted'));
        $this->redirect(route('app.payment-methods.index'), navigate: true);
    }

    public function render()
    {
        return view('livewire.app.payment-methods.form')
            ->title($this->isEditing() ? __('Edit payment method') : __('New payment method'));
    }
}
