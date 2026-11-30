<?php

use App\Filament\Tenant\Resources\UserResource\Pages\CreateUser;
use App\Models\Company;
use App\Models\Tenants\User;
use Filament\Facades\Filament;
use Livewire\Livewire;
use Tests\RefreshDatabaseWithTenant;

use function Pest\Laravel\actingAs;

uses(RefreshDatabaseWithTenant::class);

test('a user created in the panel joins the current company', function () {
    $owner = User::first();
    actingAs($owner);
    Filament::setCurrentPanel(Filament::getPanel('tenant'));

    Livewire::test(CreateUser::class)
        ->fillForm([
            'name' => 'Kasir Baru',
            'email' => 'kasir.baru@toko.test',
            'password' => 'password',
            'password_confirmation' => 'password',
        ])
        ->call('create');

    $user = User::where('email', 'kasir.baru@toko.test')->firstOrFail();

    expect($user->companies()->whereKey(Company::currentId())->exists())->toBeTrue()
        ->and($user->roles)->toHaveCount(1);
});
