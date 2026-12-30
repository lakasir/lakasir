<?php

namespace App\Livewire\App\Suppliers;

use App\Features\Supplier as SupplierFeature;
use App\Livewire\App\FormScreen;
use App\Models\Tenants\Supplier;
use Illuminate\Database\Eloquent\Model;

/**
 * @extends FormScreen<Supplier>
 */
class Form extends FormScreen
{
    public const PHONE_RULE = 'regex:/^(\\+?\\d{1,3}[-.\\s]?)?(\\(?\\d{3}\\)?[-.\\s]?)?\\d{3}[-.\\s]?\\d{4}$/';

    protected ?string $feature = SupplierFeature::class;

    protected function model(): string
    {
        return Supplier::class;
    }

    public static function fieldRules(): array
    {
        return [
            'name' => ['required', 'string', 'max:255'],
            'phone_number' => ['required', 'string', 'max:30', self::PHONE_RULE],
            'contact_name' => ['nullable', 'string', 'max:255'],
            'email' => ['nullable', 'string', 'max:255'],
            'address' => ['nullable', 'string'],
            'city' => ['nullable', 'string', 'max:255'],
            'country' => ['nullable', 'string', 'max:255'],
            'postal_code' => ['nullable', 'string', 'max:20'],
        ];
    }

    public static function fieldLabels(): array
    {
        return [
            'name' => __('Name'),
            'phone_number' => __('Phone number'),
            'contact_name' => __('Contact name'),
            'email' => __('Email'),
            'address' => __('Address'),
            'city' => __('City'),
            'country' => __('Country'),
            'postal_code' => __('Postal code'),
        ];
    }

    protected function rules(): array
    {
        return self::fieldRules();
    }

    protected function labels(): array
    {
        return self::fieldLabels();
    }

    protected function redirectTo(Model $record): string
    {
        return route('app.suppliers.show', ['record' => $record->getKey()]);
    }

    public function render()
    {
        return view('livewire.app.suppliers.form')
            ->title($this->isEditing() ? __('Edit supplier') : __('New supplier'));
    }
}
