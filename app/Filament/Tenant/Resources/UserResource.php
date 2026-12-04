<?php

namespace App\Filament\Tenant\Resources;

use App\Constants\Role as RoleName;
use App\Features\Role;
use App\Filament\Tenant\Resources\UserResource\Pages;
use App\Models\Company;
use App\Models\Tenants\Role as RoleModel;
use App\Models\Tenants\User;
use App\Services\UserCompanyAssignment;
use App\Traits\HasTranslatableResource;
use Filament\Facades\Filament;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Form;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Tables;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Hash;

class UserResource extends Resource
{
    use HasTranslatableResource;

    protected static ?string $model = User::class;

    protected static ?string $navigationIcon = 'heroicon-o-users';

    public static function form(Form $form): Form
    {
        return $form
            ->schema([
                TextInput::make('name')
                    ->label('Name')
                    ->required(),
                TextInput::make('email')
                    ->label('Email')
                    ->unique(ignoreRecord: true)
                    ->email()
                    ->required(),
                TextInput::make('profile.phone')
                    ->label('Phone'),
                TextInput::make('profile.address')
                    ->label('Address'),
                TextInput::make('password')
                    ->password()
                    ->revealable(filament()->arePasswordsRevealable())
                    ->dehydrateStateUsing(fn ($state): string => Hash::make($state))
                    ->dehydrated(fn (?string $state): bool => filled($state))
                    ->required(fn (string $operation): bool => $operation === 'create')
                    ->rules('confirmed'),
                TextInput::make('password_confirmation')
                    ->password()
                    ->revealable(filament()->arePasswordsRevealable())
                    ->label('Confirm New Password'),
                Select::make('companies')
                    ->label('Companies')
                    ->multiple()
                    ->relationship(
                        'companies',
                        'name',
                        fn (Builder $query) => $query->whereKey(static::assignableCompanyIds()),
                    )
                    ->visible(fn (): bool => static::assignableCompanyIds() !== [])
                    ->preload()
                    ->saveRelationshipsUsing(function (User $record, $state): void {
                        $actor = Filament::auth()->user();

                        if (! $actor instanceof User) {
                            return;
                        }

                        $warnings = app(UserCompanyAssignment::class)->sync($record, $state, $actor);

                        foreach ($warnings as $warning) {
                            Notification::make()
                                ->title($warning)
                                ->warning()
                                ->send();
                        }
                    }),
                Select::make('roles')
                    ->label('Roles')
                    ->default(fn (): ?int => RoleModel::query()
                        ->where('name', RoleName::admin)
                        ->where('company_id', Company::currentId())
                        ->value('id'))
                    ->visible(hasFeatureAndPermission(Role::class))
                    ->relationship('roles', 'name')
                    ->saveRelationshipsUsing(fn (User $record, $state) => $record->syncRoles(
                        array_map('intval', array_filter((array) $state)),
                    )),
            ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->query(function () {
                $companyId = Company::currentId();

                return User::query()
                    ->with('companies')
                    ->whereHas('companies', fn ($q) => $q->whereKey($companyId))
                    ->whereNot('id', auth()->id());
            })
            ->defaultSort('created_at', 'desc')
            ->columns([
                TextColumn::make('name')
                    ->searchable(),
                TextColumn::make('email')
                    ->searchable(),
                TextColumn::make('profile.phone')
                    ->searchable()
                    ->label('Phone'),
                TextColumn::make('profile.address')
                    ->label('Address'),
                TextColumn::make('companies.name')
                    ->label('Companies')
                    ->badge()
                    ->separator(','),
                TextColumn::make('roles.0.name')
                    ->visible(hasFeatureAndPermission(Role::class))
                    ->label('Role'),
                Tables\Columns\IconColumn::make('owner_in_shop')
                    ->label('Owner')
                    ->boolean()
                    ->getStateUsing(fn (User $record): bool => $record->isOwner()),
            ])
            ->filters([
                Tables\Filters\TrashedFilter::make(),
            ])
            ->actions([
                Tables\Actions\EditAction::make(),
                Tables\Actions\DeleteAction::make(),
                Tables\Actions\RestoreAction::make(),
            ])
            ->bulkActions([
                Tables\Actions\BulkActionGroup::make([
                    Tables\Actions\DeleteBulkAction::make(),
                ]),
            ]);
    }

    /**
     * @return array<int, int>
     */
    public static function assignableCompanyIds(): array
    {
        $actor = Filament::auth()->user();

        if (! $actor instanceof User) {
            return [];
        }

        return app(UserCompanyAssignment::class)->assignableIds($actor);
    }

    public static function getRelations(): array
    {
        return [];
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListUsers::route('/'),
            'create' => Pages\CreateUser::route('/create'),
            'edit' => Pages\EditUser::route('/{record}/edit'),
        ];
    }
}
