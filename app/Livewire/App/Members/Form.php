<?php

namespace App\Livewire\App\Members;

use App\Features\Member as MemberFeature;
use App\Livewire\App\FormScreen;
use App\Models\Company;
use App\Models\Tenants\Member;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Validation\Rule;

/**
 * @extends FormScreen<Member>
 */
class Form extends FormScreen
{
    protected ?string $feature = MemberFeature::class;

    protected function model(): string
    {
        return Member::class;
    }

    protected function rules(): array
    {
        return [
            'identity_type' => ['nullable', Rule::in(array_keys($this->identityTypes()))],
            'identity_number' => ['required', 'string', 'max:255'],
            'name' => ['required', 'string', 'max:255'],
            'code' => ['nullable', 'string', 'max:255', Rule::unique(Member::class, 'code')->where('company_id', $this->companyId())->ignore($this->recordId)],
            'address' => ['nullable', 'string', 'max:255'],
            'email' => ['nullable', 'string', 'max:255', Rule::unique(Member::class, 'email')->where('company_id', $this->companyId())->ignore($this->recordId)],
            'joined_date' => ['nullable', 'date'],
        ];
    }

    protected function labels(): array
    {
        return [
            'identity_type' => __('Identity type'),
            'identity_number' => __('Identity number'),
            'name' => __('Name'),
            'code' => __('Code'),
            'address' => __('Address'),
            'email' => __('Contact'),
            'joined_date' => __('Joined date'),
        ];
    }

    protected function fillFrom(Model $record): array
    {
        $data = parent::fillFrom($record);
        $data['joined_date'] = $record->joined_date ? substr((string) $record->joined_date, 0, 10) : null;

        return $data;
    }

    /**
     * @return array<string, string>
     */
    public function identityTypes(): array
    {
        return [
            'sim' => 'Sim',
            'ktp' => 'Ktp',
            'other' => __('Other'),
        ];
    }

    protected function persist(array $data, ?Model $record): Model
    {
        $data = array_map(fn ($value) => $value === '' ? null : $value, $data);

        return parent::persist($data, $record);
    }

    protected function redirectTo(Model $record): string
    {
        return route('app.members.show', ['record' => $record->getKey()]);
    }

    private function companyId(): ?int
    {
        return Company::currentId();
    }

    public function render()
    {
        return view('livewire.app.members.form')
            ->title($this->isEditing() ? __('Edit member') : __('New member'));
    }
}
