<?php

namespace App\Filament\Tenant\Resources;

use App\Filament\Tenant\Resources\RoleResource\Pages;
use App\Models\Tenants\Role;
use App\Models\Tenants\User;
use App\Services\RoleAssignment;
use App\Traits\HasTranslatableResource;
use Filament\Facades\Filament;
use Filament\Forms\Components\CheckboxList;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Form;
use Filament\Resources\Resource;
use Filament\Tables;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\In;

class RoleResource extends Resource
{
    use HasTranslatableResource;

    protected static ?string $model = Role::class;

    protected static ?string $navigationIcon = 'heroicon-o-list-bullet';

    public static function form(Form $form): Form
    {
        return $form
            ->schema([
                TextInput::make('name')
                    ->translateLabel()
                    ->required(),
                CheckboxList::make('webPermissions')
                    ->label('Web app permissions')
                    ->bulkToggleable()
                    ->columns(4)
                    ->relationship(
                        titleAttribute: 'name',
                        modifyQueryUsing: fn ($query) => static::heldPermissions($query, 'web')
                    )
                    ->nestedRecursiveRules([static::offeredOnly(...)])
                    ->noSearchResultsMessage('No permissions found.')
                    ->searchable(),
                CheckboxList::make('mobilePermissions')
                    ->label('Mobile app permissions')
                    ->bulkToggleable()
                    ->columns(4)
                    ->relationship(
                        titleAttribute: 'name',
                        modifyQueryUsing: fn ($query) => static::heldPermissions($query, 'sanctum')
                    )
                    ->nestedRecursiveRules([static::offeredOnly(...)])
                    ->noSearchResultsMessage('No permissions found.')
                    ->searchable(),
            ])->columns(1);
    }

    /**
     * Only what the user holds can be given or taken away. Other permissions
     * of the role are not in the list and stay as they are.
     */
    protected static function heldPermissions(Builder $query, string $guard): Builder
    {
        /** @var User $actor */
        $actor = Filament::auth()->user();

        return $query
            ->where('guard_name', $guard)
            ->whereIn('permissions.id', app(RoleAssignment::class)->heldPermissionIds($actor));
    }

    protected static function offeredOnly(CheckboxList $component): In
    {
        return Rule::in(array_keys($component->getOptions()));
    }

    public static function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn (Builder $query): Builder => $query->withCount(['users as users_count']))
            ->columns([
                TextColumn::make('name')
                    ->translateLabel()
                    ->searchable()
                    ->sortable(),
                TextColumn::make('users_count')
                    ->label(__('Users'))
                    ->badge()
                    ->getStateUsing(fn (Role $record): int => $record->usersCount())
                    ->color(fn (int $state): string => $state > 0 ? 'warning' : 'gray'),
            ])
            ->filters([
                //
            ])
            ->actions([
                Tables\Actions\EditAction::make(),
            ])
            ->bulkActions([
                Tables\Actions\BulkActionGroup::make([
                    Tables\Actions\DeleteBulkAction::make()
                        ->using(fn (Collection $records) => $records
                            ->filter(fn (Role $role): bool => static::canDelete($role))
                            ->each(fn (Role $role) => $role->delete())),
                ]),
            ]);
    }

    public static function getRelations(): array
    {
        return [
            //
        ];
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListRoles::route('/'),
            'edit' => Pages\EditRole::route('/{record}/edit'),
            'create' => Pages\CreateRole::route('/create'),
        ];
    }
}
