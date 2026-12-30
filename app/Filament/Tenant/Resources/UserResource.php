<?php

namespace App\Filament\Tenant\Resources;

use App\Constants\Role as RoleName;
use App\Features\Role;
use App\Filament\Tenant\Resources\UserResource\Pages;
use App\Models\Company;
use App\Models\Tenants\User;
use App\Services\RoleAssignment;
use App\Services\UserCompanyAssignment;
use App\Traits\HasTranslatableResource;
use Closure;
use Filament\Facades\Filament;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Form;
use Filament\Resources\Resource;
use Filament\Tables;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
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
                    ->disabled(static::accountLocked(...))
                    ->required(),
                TextInput::make('email')
                    ->label('Email')
                    ->disabled(static::accountLocked(...))
                    ->helperText(fn (?User $record): ?string => static::accountLocked($record)
                        ? __('This account belongs to a shop owner or is used in another shop, so you can only change its role here.')
                        : null)
                    ->unique(ignoreRecord: true)
                    ->email()
                    ->required(),
                TextInput::make('profile.phone')
                    ->label('Phone')
                    ->disabled(static::accountLocked(...)),
                TextInput::make('profile.address')
                    ->label('Address')
                    ->disabled(static::accountLocked(...)),
                TextInput::make('password')
                    ->disabled(static::accountLocked(...))
                    ->password()
                    ->revealable(filament()->arePasswordsRevealable())
                    ->dehydrateStateUsing(fn ($state): string => Hash::make($state))
                    ->dehydrated(fn (?string $state, ?User $record): bool => filled($state) && ! static::accountLocked($record))
                    ->required(fn (string $operation): bool => $operation === 'create')
                    ->rules('confirmed'),
                TextInput::make('password_confirmation')
                    ->disabled(static::accountLocked(...))
                    ->password()
                    ->revealable(filament()->arePasswordsRevealable())
                    ->label('Confirm New Password'),
                Select::make('roles')
                    ->label('Roles')
                    ->default(fn (): ?int => app(RoleAssignment::class)
                        ->assignableRoles(static::actor())
                        ->firstWhere('name', RoleName::admin)?->getKey())
                    ->visible(hasFeatureAndPermission(Role::class))
                    ->disabled(fn (?User $record): bool => $record !== null
                        && ! app(RoleAssignment::class)->mayChangeRoleOf(static::actor(), $record))
                    ->relationship('roles', 'name', fn (Builder $query, ?User $record): Builder => $query->whereKey([
                        ...app(RoleAssignment::class)->assignableRoles(static::actor())->modelKeys(),
                        ...($record?->roles()->pluck('roles.id')->all() ?? []),
                    ]))
                    ->rule(fn (?User $record): Closure => function (string $attribute, mixed $value, Closure $fail) use ($record): void {
                        if ($reason = app(RoleAssignment::class)->refusal(static::actor(), $record, static::roleIds($value))) {
                            $fail($reason);
                        }
                    })
                    ->saveRelationshipsUsing(fn (User $record, $state) => app(RoleAssignment::class)
                        ->assign(static::actor(), $record, static::roleIds($state))),
            ]);
    }

    protected static function actor(): User
    {
        /** @var User $actor */
        $actor = Filament::auth()->user();

        return $actor;
    }

    /**
     * @return array<int, int>
     */
    protected static function roleIds(mixed $state): array
    {
        return array_map('intval', array_filter((array) $state));
    }

    public static function accountLocked(?User $record): bool
    {
        $actor = Filament::auth()->user();

        return $record !== null
            && ! ($actor instanceof User && app(UserCompanyAssignment::class)->mayChangeAccount($actor, $record));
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
                    Tables\Actions\DeleteBulkAction::make()
                        ->using(fn (Collection $records) => $records
                            ->filter(fn (User $record): bool => static::canDelete($record))
                            ->each(fn (User $record) => $record->delete())),
                ]),
            ]);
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
