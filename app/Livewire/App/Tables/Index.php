<?php

namespace App\Livewire\App\Tables;

use App\Livewire\App\ListScreen;
use App\Models\Tenants\Table;
use Illuminate\Database\Eloquent\Builder;

/**
 * @extends ListScreen<Table>
 */
class Index extends ListScreen
{
    protected string|array|null $permission = 'read table';

    protected function query(): Builder
    {
        return Table::query()->orderBy('number')->orderBy('id');
    }

    protected function searchColumns(): array
    {
        return ['number'];
    }

    public function render()
    {
        return view('livewire.app.tables.index')->title(__('Tables'));
    }
}
