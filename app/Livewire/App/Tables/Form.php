<?php

namespace App\Livewire\App\Tables;

use App\Livewire\App\FormScreen;
use App\Models\Tenants\Table;
use Illuminate\Database\Eloquent\Model;

/**
 * @extends FormScreen<Table>
 */
class Form extends FormScreen
{
    protected function model(): string
    {
        return Table::class;
    }

    protected function rules(): array
    {
        return [
            'number' => ['required', 'string', 'max:255'],
        ];
    }

    protected function labels(): array
    {
        return ['number' => __('Number')];
    }

    protected function redirectTo(Model $record): string
    {
        return route('app.tables.index');
    }

    public function render()
    {
        return view('livewire.app.tables.form')
            ->title($this->isEditing() ? __('Edit table') : __('New table'));
    }
}
