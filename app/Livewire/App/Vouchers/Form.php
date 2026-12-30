<?php

namespace App\Livewire\App\Vouchers;

use App\Features\Voucher as VoucherFeature;
use App\Livewire\App\Concerns\ConfirmsDeletion;
use App\Livewire\App\FormScreen;
use App\Models\Company;
use App\Models\Tenants\Voucher;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Validation\Rule;

/**
 * @extends FormScreen<Voucher>
 */
class Form extends FormScreen
{
    use ConfirmsDeletion;

    protected ?string $feature = VoucherFeature::class;

    protected function model(): string
    {
        return Voucher::class;
    }

    protected function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:255'],
            'code' => ['required', 'string', 'max:255', Rule::unique(Voucher::class, 'code')->where('company_id', Company::currentId())->ignore($this->recordId)],
            'type' => ['required', Rule::in(array_keys($this->types()))],
            'nominal' => array_values(array_filter([
                'required',
                'numeric',
                'min:0',
                ($this->form['type'] ?? null) === 'percentage' ? 'max:100' : null,
            ])),
            'kuota' => ['required', 'integer', 'min:0'],
            'start_date' => ['required', 'date'],
            'expired' => ['required', 'date', 'after_or_equal:form.start_date'],
            'minimal_buying' => ['required', 'numeric', 'min:0'],
        ];
    }

    protected function labels(): array
    {
        return [
            'name' => __('Name'),
            'code' => __('Code'),
            'type' => __('Type'),
            'nominal' => __('Nominal'),
            'kuota' => __('Kuota'),
            'start_date' => __('Start date'),
            'expired' => __('Expired'),
            'minimal_buying' => __('Minimal buying'),
        ];
    }

    /**
     * @return array<string, string>
     */
    public function types(): array
    {
        return [
            'percentage' => __('Percentage'),
            'flat' => __('Flat'),
        ];
    }

    protected function fillFrom(Model $record): array
    {
        $data = parent::fillFrom($record);
        $data['start_date'] = substr((string) $record->start_date, 0, 10);
        $data['expired'] = substr((string) $record->expired, 0, 10);

        return $data;
    }

    protected function redirectTo(Model $record): string
    {
        return route('app.vouchers.index');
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
        return view('livewire.app.vouchers.form')
            ->title($this->isEditing() ? __('Edit voucher') : __('New voucher'));
    }
}
