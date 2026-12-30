<?php

namespace App\Livewire\App\Suppliers;

use App\Features\Supplier as SupplierFeature;
use App\Livewire\App\Concerns\SelectsRows;
use App\Livewire\App\ListScreen;
use App\Models\Tenants\Supplier;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Gate;

/**
 * @extends ListScreen<Supplier>
 */
class Index extends ListScreen
{
    use SelectsRows;

    protected string|array|null $permission = 'read supplier';

    protected ?string $feature = SupplierFeature::class;

    protected function query(): Builder
    {
        return Supplier::query()->withCount('purchasings')->latest('id');
    }

    protected function searchColumns(): array
    {
        return [
            'name',
            'phone_number',
            'contact_name',
            'email',
        ];
    }

    protected function applyFilters(Builder $query, array $filters): Builder
    {
        return match ($filters['trashed'] ?? null) {
            'with' => $query->withTrashed(),
            'only' => $query->onlyTrashed(),
            default => $query,
        };
    }

    public function restore(int $id): void
    {
        $supplier = Supplier::onlyTrashed()->findOrFail($id);

        abort_unless(Gate::allows('restore', $supplier), 403);

        $supplier->restore();
        $this->forgetRows();
        $this->toast(__('Restored'));
    }

    public function canRestore(Supplier $supplier): bool
    {
        return $supplier->trashed() && Gate::allows('restore', $supplier);
    }

    public function render()
    {
        return view('livewire.app.suppliers.index')->title(__('Suppliers'));
    }
}
