<?php

namespace App\Filament\Tenant\Resources;

use App\Enums\SalesChannel;
use App\Features\ProductInitialPrice;
use App\Filament\Tenant\Resources\SellingResource\Pages;
use App\Models\Tenants\Profile;
use App\Models\Tenants\Selling;
use App\Models\Tenants\Setting;
use App\Models\Tenants\User;
use App\Services\Tenants\DashboardService;
use App\Services\Tenants\InitialPriceLock;
use App\Traits\HasTranslatableResource;
use Filament\Forms\Components\DatePicker;
use Filament\Resources\Resource;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Contracts\HasTable;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;

class SellingResource extends Resource
{
    use HasTranslatableResource;

    protected static ?string $model = Selling::class;

    protected static ?string $navigationIcon = 'heroicon-o-banknotes';

    protected static ?string $navigationLabel = 'Selling History';

    public static function getBreadcrumb(): string
    {
        return __('Selling History');
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('created_at', 'desc')
            ->columns([
                TextColumn::make('code')
                    ->searchable()
                    ->sortable(),
                TextColumn::make('user.name')
                    ->label(__('Cashier'))
                    ->searchable(query: function (Builder $query, string $search): Builder {
                        return $query->whereHas('user', function (Builder $query) use ($search) {
                            return $query
                                ->where('email', 'like', "%{$search}%")
                                ->orWhere('name', 'like', "%{$search}%");
                        });
                    }),
                TextColumn::make('member.name')
                    ->translateLabel()
                    ->default('-'),
                TextColumn::make('customer_number')
                    ->translateLabel()
                    ->default('-'),
                TextColumn::make('date')
                    ->dateTime(timezone: Profile::currentTimezone())
                    ->translateLabel(),
                TextColumn::make('channel')
                    ->translateLabel()
                    ->badge()
                    ->toggleable()
                    ->placeholder(__('Direct sale'))
                    ->formatStateUsing(fn ($state): string => ($state instanceof SalesChannel ? $state : SalesChannel::tryFrom((string) $state))?->label() ?? '-'),
                TextColumn::make('fee')
                    ->translateLabel()
                    ->toggleable(isToggledHiddenByDefault: true)
                    ->money(Setting::get('currency', 'IDR')),
                TextColumn::make('net_total_price')
                    ->translateLabel()
                    ->toggleable(isToggledHiddenByDefault: true)
                    ->money(Setting::get('currency', 'IDR')),
                TextColumn::make('grand_total_price')
                    ->translateLabel()
                    ->sortable()
                    ->money(Setting::get('currency', 'IDR')),
                TextColumn::make('total_price')
                    ->translateLabel()
                    ->sortable()
                    ->money(Setting::get('currency', 'IDR')),
                TextColumn::make('tax_price')
                    ->translateLabel()
                    ->sortable()
                    ->visible(feature(ProductInitialPrice::class))
                    ->money(Setting::get('currency', 'IDR')),
                TextColumn::make('total_cost')
                    ->translateLabel()
                    ->sortable()
                    ->visible(fn (): bool => feature(ProductInitialPrice::class) && ! InitialPriceLock::locked())
                    ->money(Setting::get('currency', 'IDR')),
            ])
            ->searchPlaceholder('Search (Code, User, Customer Number')
            ->header(fn (HasTable $livewire): View => view('filament.tenant.resources.sellings.headers.overview', [
                'revenue' => fn (): float => app(DashboardService::class)->revenueOf($livewire->getFilteredTableQuery()),
            ]))
            ->filters([
                SelectFilter::make('user_id')
                    ->label(__('Cashier'))
                    // Only the three columns the label needs, not whole models.
                    ->options(User::query()->get(['id', 'name', 'email'])->mapWithKeys(fn (User $user) => [$user->id => $user->cashier_name])),
                Filter::make('date')
                    ->form([
                        DatePicker::make('start_date')
                            ->native(false)
                            ->format('Y-m-d')
                            ->timezone(Profile::currentTimezone())
                            ->date()
                            ->closeOnDateSelection(),
                        DatePicker::make('end_date')
                            ->native(false)
                            ->format('Y-m-d')
                            ->timezone(Profile::currentTimezone())
                            ->date()
                            ->closeOnDateSelection(),
                    ])
                    ->indicateUsing(function (array $data): ?string {
                        if (! ($data['start_date'] && $data['end_date'])) {
                            return null;
                        }

                        return Carbon::parse($data['start_date'])->toFormattedDateString().' s/d '.Carbon::parse($data['end_date'])->toFormattedDateString();
                    })
                    ->query(function (Builder $query, array $data): Builder {
                        $timezone = Profile::currentTimezone();

                        return $query
                            ->when($data['start_date'], fn (Builder $query, string $date) => $query
                                ->where('date', '>=', Carbon::parse($date, $timezone)->startOfDay()->utc()))
                            ->when($data['end_date'], fn (Builder $query, string $date) => $query
                                ->where('date', '<', Carbon::parse($date, $timezone)->startOfDay()->addDay()->utc()));
                    }),
            ])
            ->deferFilters();
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListSellings::route('/'),
            'view' => Pages\ViewSelling::route('/{record}'),
        ];
    }
}
