<?php

namespace App\Livewire\App\Companies;

use App\Livewire\App\ListScreen;
use App\Models\Company;
use Illuminate\Database\Eloquent\Builder;

/**
 * @extends ListScreen<Company>
 */
class Index extends ListScreen
{
    protected bool $deletes = false;

    protected function authorizeScreen(): void
    {
        abort_unless(CompanyAccess::allows(), 403);
    }

    protected function query(): Builder
    {
        return Company::query()->hasUser()->orderBy('name');
    }

    protected function searchColumns(): array
    {
        return ['name'];
    }

    public function render()
    {
        return view('livewire.app.companies.index')->title(__('Shops'));
    }
}
