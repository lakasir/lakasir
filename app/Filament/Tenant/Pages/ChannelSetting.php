<?php

namespace App\Filament\Tenant\Pages;

use App\Enums\SalesChannel;
use App\Models\Tenants\PaymentMethod;
use App\Models\Tenants\Setting;
use App\Services\Tenants\ChannelFeeSettings;
use App\Traits\HasTranslatableResource;
use Filament\Actions\Action;
use Filament\Actions\Contracts\HasActions;
use Filament\Forms\Components\Section;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Concerns\InteractsWithForms;
use Filament\Forms\Contracts\HasForms;
use Filament\Forms\Form;
use Filament\Notifications\Notification;
use Filament\Pages\Concerns\InteractsWithFormActions;
use Filament\Pages\Page;

/**
 * The platform cut per delivery channel: percent, fixed, and the VAT charged on
 * the commission. Written to Setting, read at the till by ChannelFeeSettings.
 */
class ChannelSetting extends Page implements HasActions, HasForms
{
    use HasTranslatableResource, InteractsWithFormActions, InteractsWithForms;

    public static ?string $label = 'Channel Setting';

    protected static ?string $navigationIcon = 'heroicon-o-truck';

    protected static string $view = 'filament.tenant.pages.channel-setting';

    public ?array $data = [];

    public static function canAccess(): bool
    {
        return can('access channel setting');
    }

    public function mount(): void
    {
        $settings = app(ChannelFeeSettings::class);

        $channels = [];
        foreach (SalesChannel::cases() as $case) {
            if (! $case->isDelivery()) {
                continue;
            }
            $channels[$case->value] = [
                'percent' => $settings->percent($case),
                'fixed' => $settings->fixed($case),
            ];
        }

        $this->form->fill([
            'ppn' => $settings->ppn(),
            'channels' => $channels,
        ]);
    }

    public function form(Form $form): Form
    {
        return $form->schema([
            TextInput::make('ppn')
                ->label(__('VAT on platform commission (%)'))
                ->helperText(__('VAT on the platform commission, not the sales tax charged to the customer.'))
                ->numeric()
                ->minValue(0)
                ->maxValue(100)
                ->suffix('%')
                ->default(0),
            Section::make(__('Delivery channels'))
                ->schema(fn (): array => collect(SalesChannel::cases())
                    ->filter(fn (SalesChannel $case): bool => $case->isDelivery())
                    ->map(fn (SalesChannel $case): Section => Section::make($case->label())
                        ->schema([
                            TextInput::make('channels.'.$case->value.'.percent')
                                ->label(__('Commission (%)'))
                                ->numeric()
                                ->minValue(0)
                                ->maxValue(100)
                                ->suffix('%'),
                            TextInput::make('channels.'.$case->value.'.fixed')
                                ->label(__('Fixed fee per order'))
                                ->numeric()
                                ->minValue(0),
                        ])
                        ->columns(2))
                    ->values()
                    ->all()),
        ])->statePath('data');
    }

    public function getFormActions(): array
    {
        return [
            Action::make('save')
                ->label(__('Save'))
                ->submit('save'),
        ];
    }

    public function save(): void
    {
        $data = $this->form->getState();

        foreach ($data['channels'] ?? [] as $value => $channel) {
            $case = SalesChannel::tryFrom($value);
            if (! $case) {
                continue;
            }

            $percent = (float) ($channel['percent'] ?? 0);
            $fixed = (float) ($channel['fixed'] ?? 0);

            Setting::set(ChannelFeeSettings::percentKey($case), $percent);
            Setting::set(ChannelFeeSettings::fixedKey($case), $fixed);

            if ($percent > 0 || $fixed > 0) {
                PaymentMethod::forChannel($case);
            }
        }

        Setting::set(ChannelFeeSettings::PPN_KEY, (float) ($data['ppn'] ?? 0));

        Notification::make()
            ->title(__('Success'))
            ->success()
            ->send();

        $this->mount();
    }
}
