<?php

namespace App\Livewire\App\Categories;

use App\Livewire\App\Concerns\ConfirmsDeletion;
use App\Livewire\App\FormScreen;
use App\Models\Tenants\Category;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/**
 * CategoryResource create / edit (name), with the edit page's delete action.
 *
 * @extends FormScreen<Category>
 */
class Form extends FormScreen
{
    use ConfirmsDeletion;

    protected string|array|null $permission = 'read category';

    protected function model(): string
    {
        return Category::class;
    }

    protected function rules(): array
    {
        return ['name' => ['required', 'string', 'max:255']];
    }

    protected function labels(): array
    {
        return ['name' => __('Name')];
    }

    protected function redirectTo(Model $record): string
    {
        return route('app.categories.index');
    }

    protected function deletableQuery(): Builder
    {
        return Category::query();
    }

    protected function afterDelete(Model $record): void
    {
        $this->flashToast(__('Deleted'));
        $this->redirect(route('app.categories.index'), navigate: true);
    }

    public function render()
    {
        return view('livewire.app.categories.form')
            ->title($this->isEditing() ? __('Edit category') : __('New category'));
    }
}
