<?php

namespace App\Livewire\App\Purchasings;

use App\Constants\PurchasingStatus;
use App\Features\Purchasing as PurchasingFeature;
use App\Features\Supplier as SupplierFeature;
use App\Livewire\App\FormScreen;
use App\Livewire\App\Suppliers\Form as SupplierForm;
use App\Models\Tenants\PaymentMethod;
use App\Models\Tenants\Purchasing;
use App\Models\Tenants\Supplier;
use App\Services\Tenants\PurchasingService;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Storage;
use Livewire\Attributes\Computed;
use Livewire\WithFileUploads;

/**
 * @extends FormScreen<Purchasing>
 */
class Form extends FormScreen
{
    use WithFileUploads;

    public const NUMBER_PREFIX = 'PO';

    protected ?string $feature = PurchasingFeature::class;

    public $image = null;

    /** @var array<string, mixed> */
    public array $newSupplier = [];

    public function mount(int|string|null $record = null): void
    {
        parent::mount($record);

        abort_if($this->isEditing() && $this->record->status === PurchasingStatus::approved, 403);
    }

    protected function model(): string
    {
        return Purchasing::class;
    }

    protected function rules(): array
    {
        return [
            'supplier_id' => ['required', 'integer', 'exists:suppliers,id'],
            'payment_method_id' => ['required', 'integer', 'exists:payment_methods,id'],
            'date' => ['required', 'date'],
            'due_date' => ['required', 'date'],
        ];
    }

    protected function labels(): array
    {
        return [
            'supplier_id' => __('Supplier'),
            'payment_method_id' => __('Payment method'),
            'date' => __('Date'),
            'due_date' => __('Due date'),
        ];
    }

    protected function defaults(): array
    {
        return [
            'supplier_id' => null,
            'payment_method_id' => null,
            'date' => now()->toDateString(),
            'due_date' => null,
        ];
    }

    protected function fillFrom(Model $record): array
    {
        return [
            'supplier_id' => $record->supplier_id,
            'payment_method_id' => $record->payment_method_id,
            'date' => $record->date ? Carbon::parse($record->date)->toDateString() : null,
            'due_date' => $record->due_date ? Carbon::parse($record->due_date)->toDateString() : null,
        ];
    }

    public function save(): void
    {
        $this->validate(['image' => ['nullable', 'image', 'max:5120']], [], ['image' => __('Image')]);

        parent::save();
    }

    protected function persist(array $data, ?Model $record): Model
    {
        $service = new PurchasingService;

        if ($this->image) {
            $data['image'] = $this->image->store('', config('filesystems.upload_disk'));
        }

        if ($record) {
            return $service->update($record->getKey(), $data);
        }

        $data['user_id'] = auth()->id();
        $data['number'] = $service->generateNumber(self::NUMBER_PREFIX);

        return $service->create($data);
    }

    protected function redirectTo(Model $record): string
    {
        return route('app.purchasings.show', ['record' => $record->getKey()]);
    }

    #[Computed]
    public function suppliers(): array
    {
        return Supplier::query()->orderBy('name')->pluck('name', 'id')->all();
    }

    #[Computed]
    public function paymentMethods(): array
    {
        return PaymentMethod::query()->orderBy('name')->pluck('name', 'id')->all();
    }

    #[Computed]
    public function supplierPhone(): ?string
    {
        return filled($this->form['supplier_id'] ?? null) ? Supplier::find($this->form['supplier_id'])?->phone_number : null;
    }

    public function imageUrl(): ?string
    {
        $path = $this->record?->image;

        return $path ? Storage::disk(config('filesystems.upload_disk'))->url($path) : null;
    }

    public function canCreateSupplier(): bool
    {
        return $this->allows('create supplier', SupplierFeature::class);
    }

    public function openSupplierSheet(): void
    {
        $this->authorizeTo('create supplier', SupplierFeature::class);
        $this->newSupplier = array_fill_keys(array_keys(SupplierForm::fieldRules()), null);
        $this->resetValidation();
        $this->openSheet('new-supplier');
    }

    public function createSupplier(): void
    {
        $this->authorizeTo('create supplier', SupplierFeature::class);

        $data = $this->validate(
            collect(SupplierForm::fieldRules())->mapWithKeys(fn ($rule, $field) => ['newSupplier.'.$field => $rule])->all(),
            [],
            collect(SupplierForm::fieldLabels())->mapWithKeys(fn ($label, $field) => ['newSupplier.'.$field => $label])->all(),
        )['newSupplier'];

        $supplier = Supplier::create($data);

        unset($this->suppliers, $this->supplierPhone);
        $this->form['supplier_id'] = $supplier->getKey();
        $this->newSupplier = [];
        $this->closeSheet();
        $this->toast(__('Created'));
    }

    public function title(): string
    {
        return '#'.($this->isEditing() ? $this->record->number : (new PurchasingService)->generateNumber(self::NUMBER_PREFIX));
    }

    public function render()
    {
        return view('livewire.app.purchasings.form')->title($this->title());
    }
}
