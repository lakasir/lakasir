<?php

namespace App\Livewire\App\Members;

use App\Features\Member as MemberFeature;
use App\Livewire\App\Concerns\SelectsRows;
use App\Livewire\App\ListScreen;
use App\Models\Tenants\Member;
use Illuminate\Database\Eloquent\Builder;

/**
 * @extends ListScreen<Member>
 */
class Index extends ListScreen
{
    use SelectsRows;

    protected string|array|null $permission = 'read member';

    protected ?string $feature = MemberFeature::class;

    protected function query(): Builder
    {
        return Member::query()->latest('created_at')->latest('id');
    }

    protected function searchColumns(): array
    {
        return [
            'id',
            'name',
            'code',
            'address',
            'email',
            'identity_number',
        ];
    }

    public function render()
    {
        return view('livewire.app.members.index')->title(__('Members'));
    }
}
