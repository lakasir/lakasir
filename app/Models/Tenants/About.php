<?php

namespace App\Models\Tenants;

use App\Constants\ImageUpload;
use App\Filament\Tenant\Resources\Traits\HasUploadFileField;
use App\Traits\BelongsToCompany;
use Filament\Forms\Components\Actions;
use Filament\Forms\Components\Actions\Action;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Get;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Tapp\FilamentTimezoneField\Forms\Components\TimezoneSelect;

/**
 * @mixin IdeHelperAbout
 */
class About extends Model
{
    use BelongsToCompany, HasFactory,
        HasUploadFileField;

    protected $guarded = ['id'];

    public static function form(): array
    {
        return [
            TextInput::make('shop_name')
                ->required()
                ->translateLabel(),
            Select::make('business_type')
                ->translateLabel()
                ->options([
                    'retail' => __('Retail'),
                    'wholesale' => __('Wholesale'),
                    'fnb' => __('F&B'),
                    'fashion' => __('Fashion'),
                    'pharmacy' => __('Pharmacy'),
                    'other' => __('Other'),
                ])
                ->live()
                ->required(),
            TextInput::make('other_business_type')
                ->label('Lainnya')
                ->visible(fn (Get $get): bool => $get('business_type') == 'other')
                ->required(fn (Get $get): bool => $get('business_type') == 'other')
                ->string(),
            Textarea::make('shop_location')
                ->required()
                ->translateLabel(),
            TimezoneSelect::make('timezone')
                ->label(__('Timezone'))
                ->helperText(__('Decides the day of a sale, report and voucher for everyone in this shop.'))
                ->searchable()
                ->required(),
            FileUpload::make('photo')
                ->disk(config('filesystems.upload_disk'))
                ->directory('profile')
                ->imageResizeMode('cover')
                ->imageCropAspectRatio('1:1')
                ->imageEditor()
                ->image()
                ->acceptedFileTypes(ImageUpload::ACCEPTED_MIME_TYPES)
                ->getUploadedFileUsing(function ($file, string|array|null $storedFileNames, $component) {
                    $static = new static;

                    return $static->getUploadedFileUsing($component, $file, $storedFileNames);
                })
                ->imageEditorMode(2)
                ->translateLabel(),
            Actions::make([
                Action::make('Save')
                    ->translateLabel()
                    ->requiresConfirmation()
                    ->action('saveAbout'),
            ]),
        ];
    }
}
