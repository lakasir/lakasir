<?php

namespace App\Livewire\App\Profile;

use App\Features\EditProfile;
use App\Livewire\App\Screen;
use App\Livewire\App\Settings\StoresUploadedFile;
use App\Models\Tenants\Profile;
use App\Models\Tenants\UploadedFile;
use App\Models\Tenants\User;
use DateTimeZone;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;
use Livewire\WithFileUploads;

/**
 * The Profile tab of the Filament GeneralSetting page, as its own screen:
 * name, email, default shop, timezone, language, photo (EditProfile flag)
 * and password.
 */
class Edit extends Screen
{
    use StoresUploadedFile;
    use WithFileUploads;

    protected string|array|null $permission = 'access general setting';

    /** @var array<string, mixed> */
    public array $form = [];

    public $photo = null;

    public bool $removePhoto = false;

    public function mount(): void
    {
        $this->fillState();
    }

    protected function fillState(): void
    {
        $user = $this->user();
        $profile = $user->profile()->first();

        $this->form = [
            'name' => $user->name,
            'email' => $user->email,
            'phone' => $profile?->phone,
            'address' => $profile?->address,
            'locale' => $profile?->locale,
            'timezone' => $profile?->timezone,
            'default_company_id' => $user->default_company_id ? (string) $user->default_company_id : null,
            'password' => null,
            'password_confirmation' => null,
        ];
        $this->photo = null;
        $this->removePhoto = false;
    }

    public function photoEnabled(): bool
    {
        return (bool) feature(EditProfile::class);
    }

    public function photoUrl(): ?string
    {
        $photo = $this->user()->profile()->value('photo');

        if (! $photo || $this->removePhoto) {
            return null;
        }

        return str_starts_with($photo, 'http') ? $photo : Storage::disk(config('filesystems.upload_disk'))->url($photo);
    }

    /**
     * @return array<string, string>
     */
    public function locales(): array
    {
        return [
            'id' => 'Bahasa Indonesia',
            'en' => 'English',
            'es' => 'Español',
            'ar' => 'العربية',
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
     * @return array<int, string>
     */
    public function companies(): array
    {
        return $this->user()->companies()->where('enabled', true)->orderBy('name')->pluck('name', 'companies.id')->all();
    }

    public function save(): void
    {
        $user = $this->user();

        $this->validate([
            'form.name' => ['nullable', 'string', 'max:255'],
            'form.email' => ['required', 'email', 'max:255', Rule::unique(User::class, 'email')->ignore($user->getKey())],
            'form.phone' => ['nullable', 'string', 'max:30'],
            'form.address' => ['nullable', 'string', 'max:255'],
            'form.timezone' => ['required', Rule::in(DateTimeZone::listIdentifiers())],
            'form.locale' => ['required', Rule::in(array_keys($this->locales()))],
            'form.default_company_id' => ['nullable', Rule::in($user->companies()->pluck('companies.id')->all())],
            'form.password' => ['nullable', 'confirmed', Password::default()],
            'photo' => ['nullable', 'image', 'max:4096'],
        ], [], [
            'form.name' => __('Name'),
            'form.email' => __('Email'),
            'form.phone' => __('Phone'),
            'form.address' => __('Address'),
            'form.timezone' => __('Timezone'),
            'form.locale' => __('Language'),
            'form.default_company_id' => __('Default shop'),
            'form.password' => __('Password'),
            'photo' => __('Photo'),
        ]);

        $data = $this->form;
        $uploadedFileId = $this->photoEnabled() && $this->photo ? $this->storeAsUploadedFile($this->photo) : null;

        DB::transaction(function () use ($user, $data, $uploadedFileId) {
            $user->fill([
                'name' => $data['name'],
                'email' => $data['email'],
            ]);
            $user->default_company_id = filled($data['default_company_id'] ?? null) ? (int) $data['default_company_id'] : null;

            if (filled($data['password'] ?? null)) {
                $user->password = Hash::make($data['password']);
            }

            $user->save();

            /** @var Profile $profile */
            $profile = $user->profile()->updateOrCreate([], [
                'phone' => $data['phone'] ?? null,
                'address' => $data['address'] ?? null,
                'locale' => $data['locale'],
                'timezone' => $data['timezone'],
            ]);

            if (! $this->photoEnabled()) {
                return;
            }

            $tmpFile = $uploadedFileId ? UploadedFile::find($uploadedFileId) : null;

            if ($tmpFile && $tmpFile->relative_path !== $profile->photo) {
                $profile->update(['photo' => $tmpFile->moveToPublic('profile', $profile->photo ?: null)]);
            } elseif (! $tmpFile && $this->removePhoto && $profile->photo) {
                $this->deletePhoto($profile);
            }
        });

        $this->flashToast(__('Success'));
        $this->redirect(route('app.profile'), navigate: false);
    }

    private function deletePhoto(Profile $profile): void
    {
        $tmpFile = UploadedFile::where('relative_path', $profile->photo)->first()
            ?? UploadedFile::where('url', $profile->photo)->first();

        if ($tmpFile) {
            $tmpFile->deleteFromPublic('profile');
        } else {
            $disk = Storage::disk(config('filesystems.upload_disk'));

            if ($disk->exists($profile->photo)) {
                $disk->delete($profile->photo);
            }
        }

        $profile->update(['photo' => null]);
    }

    private function user(): User
    {
        return User::query()->findOrFail(auth()->id());
    }

    public function render()
    {
        return view('livewire.app.profile.edit')->title(__('Profile'));
    }
}
