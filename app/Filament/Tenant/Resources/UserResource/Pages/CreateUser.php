<?php

namespace App\Filament\Tenant\Resources\UserResource\Pages;

use App\Filament\Tenant\Resources\UserResource;
use App\Models\Company;
use App\Models\Tenants\User;
use Filament\Resources\Pages\CreateRecord;

class CreateUser extends CreateRecord
{
    protected static string $resource = UserResource::class;

    protected function afterCreate(): void
    {
        /** @var User $user */
        $user = $this->record;

        if ($companyId = Company::currentId()) {
            $user->companies()->syncWithoutDetaching([$companyId]);
        }
    }

    protected function getRedirectUrl(): string
    {
        return '/member/users';

    }
}
