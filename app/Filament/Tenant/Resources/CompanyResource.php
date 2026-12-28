<?php

namespace App\Filament\Tenant\Resources;

use App\Filament\Tenant\Resources\CompanyResource\Pages;
use App\Models\Company;
use App\Models\Tenants\User;
use App\Services\ProvisionCompany;
use App\Services\UserCompanyAssignment;
use App\Traits\HasTranslatableResource;
use Closure;
use Filament\Facades\Filament;
use Filament\Forms\Components\Checkbox;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Form;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Tables;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

class CompanyResource extends Resource
{
    use HasTranslatableResource;

    protected static ?string $model = Company::class;

    protected static ?string $title = 'Companies';

    protected static ?string $navigationIcon = 'heroicon-o-building-storefront';

    protected static ?string $navigationGroup = 'Setting';

    public static function canAccess(): bool
    {
        return Filament::auth()->user()->isOwner() || can(UserCompanyAssignment::PERMISSION);
    }

    public static function form(Form $form): Form
    {
        return $form->schema([
            TextInput::make('name')
                ->required()
                ->maxLength(255),
            TextInput::make('domain')
                ->helperText(__('Optional. The POS app signs in by domain.'))
                ->maxLength(255),
            Checkbox::make('enabled')
                ->default(true)
                ->rule(fn (?Company $record): Closure => function (string $attribute, mixed $value, Closure $fail) use ($record): void {
                    if (! $value && $record?->enabled && ! app(UserCompanyAssignment::class)->mayDisable($record)) {
                        $fail(__('This is the only active shop of its owner, so it cannot be disabled.'));
                    }
                }),
            Select::make('users')
                ->label(__('Users'))
                ->multiple()
                ->relationship(
                    'users',
                    'name',
                    fn (Builder $query) => $query->whereKey(static::visibleUserIds()),
                )
                ->getOptionLabelFromRecordUsing(fn (User $record): string => "{$record->name} ({$record->email})")
                ->searchable(['name', 'email'])
                ->preload()
                ->visible(fn (?Company $record): bool => static::mayAssignUsers($record))
                ->saveRelationshipsUsing(function (Company $record, $state): void {
                    $actor = Filament::auth()->user();

                    if (! $actor instanceof User) {
                        return;
                    }

                    $warnings = app(UserCompanyAssignment::class)->syncMembers($record, $state, $actor);

                    foreach ($warnings as $warning) {
                        Notification::make()
                            ->title($warning)
                            ->warning()
                            ->send();
                    }
                }),
        ]);
    }

    /**
     * @return array<int, int>
     */
    public static function visibleUserIds(): array
    {
        $actor = Filament::auth()->user();

        if (! $actor instanceof User) {
            return [];
        }

        return app(UserCompanyAssignment::class)->visibleUserIds($actor);
    }

    /**
     * A shop's user list is only editable by someone who may assign users to
     * that shop, not merely by everyone who can open its edit page.
     */
    public static function mayAssignUsers(?Company $record): bool
    {
        $actor = Filament::auth()->user();

        return $record instanceof Company
            && $record->exists
            && $actor instanceof User
            && app(UserCompanyAssignment::class)->mayAssign($actor, $record);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(function (Builder $query) {
                /** @var Builder<Company> $query */
                return $query->hasUser();
            })
            ->columns([
                TextColumn::make('name')
                    ->searchable()
                    ->sortable(),
                TextColumn::make('domain')
                    ->placeholder('-'),
                IconColumn::make('enabled')
                    ->boolean(),
                TextColumn::make('trial_ends_at')
                    ->dateTime()
                    ->placeholder(__('No trial')),
            ])
            ->actions([
                Tables\Actions\EditAction::make(),
            ]);
    }

    /**
     * A shop is created with its own payment methods, permissions and default
     * category, then the acting user is attached as its admin.
     */
    public static function createWithOwner(array $data, ProvisionCompany $provision): Company
    {
        $company = $provision->create($data + [
            'owner' => auth()->user(),
            'provisioned_by' => 'local',
        ]);

        Notification::make()
            ->title(__('Shop created'))
            ->success()
            ->send();

        return $company;
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListCompanies::route('/'),
            'create' => Pages\CreateCompany::route('/create'),
            'edit' => Pages\EditCompany::route('/{record}/edit'),
        ];
    }
}
