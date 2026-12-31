<?php

namespace App\Livewire\App\Settings;

use App\Livewire\App\Screen;
use App\Models\License;
use App\Models\Tenants\About;
use App\Models\Tenants\Profile;
use App\Models\Tenants\Setting;
use App\Models\Tenants\User;
use App\Services\License\License as LicenseGate;
use App\Services\Tenants\AboutService;
use App\Services\Tenants\InitialPriceLock;
use DateTimeZone;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Laravel\Pennant\Feature;
use Livewire\Attributes\Url;
use Livewire\WithFileUploads;

class General extends Screen
{
    use StoresUploadedFile;
    use WithFileUploads;

    public const FEATURES = [
        'supplier',
        'purchasing',
        'receivable',
        'stock-opname',
        'voucher',
        'pos-v2',
    ];

    protected string|array|null $permission = 'access general setting';

    #[Url(except: 'about')]
    public string $tab = 'about';

    /** @var array<string, mixed> */
    public array $about = [];

    public $aboutPhoto = null;

    public bool $removeAboutPhoto = false;

    /** @var array<string, mixed> */
    public array $setting = [];

    /** @var array<string, string> */
    public array $pricePassword = [];

    /** @var array<string, bool> */
    public array $flags = [];

    public string $licenseToken = '';

    public function mount(): void
    {
        $this->fillState();
    }

    protected function fillState(): void
    {
        $about = About::first();

        $this->about = [
            'shop_name' => $about?->shop_name,
            'business_type' => $about?->business_type,
            'other_business_type' => $about?->other_business_type,
            'shop_location' => $about?->shop_location,
            'timezone' => Profile::currentTimezone(),
        ];
        $this->aboutPhoto = null;
        $this->removeAboutPhoto = false;

        $this->setting = [
            'currency' => Setting::get('currency'),
            'minimum_stock_nofication' => Setting::get('minimum_stock_nofication'),
            'default_tax' => Setting::get('default_tax'),
            'cash_drawer_enabled' => Setting::get('cash_drawer_enabled') ? '1' : '0',
            'shift_reminder_hours' => Setting::get('shift_reminder_hours'),
            'secure_initial_price_enabled' => (bool) Setting::get('secure_initial_price_enabled', false),
        ];

        $this->pricePassword = [
            'current' => '',
            'password' => '',
            'password_confirmation' => '',
        ];

        $this->flags = collect(self::FEATURES)->mapWithKeys(fn (string $name) => [$name => (bool) Feature::active($name)])->all();

        $this->licenseToken = (string) License::token();
    }

    /**
     * @return array<string, string>
     */
    public function tabs(): array
    {
        return array_filter([
            'about' => __('About'),
            'app' => __('App'),
            'feature' => $this->allows('access feature flag') ? __('Feature') : null,
            'license' => __('License'),
        ]);
    }

    /**
     * @return array<string, string>
     */
    public function businessTypes(): array
    {
        return [
            'retail' => __('Retail'),
            'wholesale' => __('Wholesale'),
            'fnb' => __('F&B'),
            'fashion' => __('Fashion'),
            'pharmacy' => __('Pharmacy'),
            'other' => __('Other'),
        ];
    }

    /**
     * @return array<string, string>
     */
    public function timezones(): array
    {
        $zones = DateTimeZone::listIdentifiers();

        return array_combine($zones, $zones);
    }

    /**
     * @return array<string, string>
     */
    public function featureLabels(): array
    {
        return [
            'supplier' => __('Supplier'),
            'purchasing' => __('Purchasing'),
            'receivable' => __('Receivable'),
            'stock-opname' => __('Stock opname'),
            'voucher' => __('Voucher'),
            'pos-v2' => 'POS V2',
        ];
    }

    public function aboutPhotoUrl(): ?string
    {
        $photo = About::first()?->photo;

        if (! $photo || $this->removeAboutPhoto) {
            return null;
        }

        return str_starts_with($photo, 'http') ? $photo : Storage::disk(config('filesystems.upload_disk'))->url($photo);
    }

    public function canManageCashDrawer(): bool
    {
        return $this->allows('enable cash drawer');
    }

    public function canSecureInitialPrice(): bool
    {
        return $this->allows('enable secure initial price');
    }

    public function canSetPricePassword(): bool
    {
        return $this->user()->isOwner();
    }

    private function user(): User
    {
        /** @var User $user */
        $user = auth()->user();

        return $user;
    }

    public function plan(): string
    {
        return app(LicenseGate::class)->plan();
    }

    public function saveAbout(AboutService $aboutService): void
    {
        $data = $this->validate([
            'about.shop_name' => ['required', 'string', 'max:255'],
            'about.business_type' => ['required', Rule::in(array_keys($this->businessTypes()))],
            'about.other_business_type' => [($this->about['business_type'] ?? null) === 'other' ? 'required' : 'nullable', 'string', 'max:255'],
            'about.shop_location' => ['required', 'string'],
            'about.timezone' => ['required', 'timezone'],
            'aboutPhoto' => ['nullable', 'image', 'max:4096'],
        ], [], [
            'about.shop_name' => __('Shop name'),
            'about.business_type' => __('Business type'),
            'about.other_business_type' => __('Other'),
            'about.shop_location' => __('Shop location'),
            'about.timezone' => __('Timezone'),
            'aboutPhoto' => __('Photo'),
        ])['about'];

        if ($this->aboutPhoto) {
            $data['uploaded_file_id'] = $this->storeAsUploadedFile($this->aboutPhoto);
        } elseif ($this->removeAboutPhoto) {
            $data['uploaded_file_id'] = null;
        }

        $aboutService->createOrUpdate($data);

        $this->fillState();
        $this->toast(__('Success'));
    }

    public function saveApp(): void
    {
        $data = $this->validate([
            'setting.currency' => ['nullable', Rule::in(['IDR', 'MXN', 'USD'])],
            'setting.minimum_stock_nofication' => ['nullable', Rule::in(['0', '5', '10', '20', '50', 0, 5, 10, 20, 50])],
            'setting.default_tax' => ['nullable', 'numeric', 'min:0', 'max:100'],
            'setting.cash_drawer_enabled' => ['nullable', Rule::in(['0', '1', 0, 1])],
            'setting.shift_reminder_hours' => ['nullable', 'integer', 'min:0'],
            'setting.secure_initial_price_enabled' => ['boolean'],
            'pricePassword.current' => ['nullable', 'required_with:pricePassword.password', 'current_password'],
            'pricePassword.password' => ['nullable', 'string', 'max:255', 'confirmed'],
        ], [], [
            'setting.currency' => __('Currency'),
            'setting.minimum_stock_nofication' => __('Minimum stock nofication'),
            'setting.default_tax' => __('Default tax'),
            'setting.cash_drawer_enabled' => __('Cash drawer'),
            'setting.shift_reminder_hours' => __('Shift reminder'),
            'setting.secure_initial_price_enabled' => __('Hide initial price'),
            'pricePassword.current' => __('Login password'),
            'pricePassword.password' => __('Initial price password'),
        ]);

        if (filled($data['pricePassword']['password'] ?? null) && $this->canSetPricePassword()) {
            InitialPriceLock::setPassword($this->user(), $data['pricePassword']['password']);
        }

        foreach ($data['setting'] as $key => $value) {
            if (in_array($key, [
                'cash_drawer_enabled',
                'shift_reminder_hours',
            ], true) && ! $this->canManageCashDrawer()) {
                continue;
            }

            if ($key === 'secure_initial_price_enabled' && ! $this->canSecureInitialPrice()) {
                continue;
            }

            Setting::set($key, $value === '' ? null : $value);
        }

        $this->fillState();
        $this->toast(__('Success'));
    }

    public function saveFeature(): void
    {
        $this->authorizeTo('access feature flag');

        foreach (self::FEATURES as $name) {
            if (! empty($this->flags[$name])) {
                Feature::activate($name);
            } else {
                Feature::deactivate($name);
            }
        }

        $this->fillState();
        $this->toast(__('Success'));
    }

    public function saveLicense(LicenseGate $license): void
    {
        $token = trim($this->licenseToken);

        $license->store($token);

        if ($token !== '' && ! $license->licensed()) {
            $this->toastError(__('Invalid license key'));
        } else {
            $this->toast(__('Success'));
        }

        $this->fillState();
    }

    public function render()
    {
        return view('livewire.app.settings.general')->title(__('General Setting'));
    }
}
