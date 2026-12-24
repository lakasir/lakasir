<?php

namespace App\Livewire\App\Settings;

use App\Jobs\RunAppUpdate;
use App\Livewire\App\Screen;
use App\Services\AppUpdateService;
use App\Services\UpdateChecker;
use Exception;
use Illuminate\Support\Facades\Cache;

/**
 * Port of the Filament Update page: current and latest version, changelog,
 * install the latest version or restore the previous backup. Hidden and
 * blocked on a hosted shop (config app.hosted), like Update::canAccess().
 */
class Update extends Screen
{
    protected string|array|null $permission = 'can update app';

    public ?string $currentVersion = null;

    public ?string $latestVersion = null;

    /** @var array<int, string> */
    public array $changelog = [];

    public bool $updateAvailable = false;

    public bool $hasPreviousVersion = false;

    public string $updateLog = '';

    public static function available(): bool
    {
        return ! config('app.hosted');
    }

    public function boot(): void
    {
        abort_unless(self::available(), 403);
    }

    public function mount(UpdateChecker $updateChecker): void
    {
        $this->currentVersion = $updateChecker->getCurrentVersion();
        $this->updateAvailable = $updateChecker->isUpdateAvailable();
        $this->latestVersion = $updateChecker->getLatestVersion();
        $this->changelog = $updateChecker->getChangelogLines();
        $this->hasPreviousVersion = $this->previousVersionExists();
    }

    public function pollLogs(): void
    {
        $this->updateLog = (string) Cache::get('update:progress', '');
    }

    public function updateApp(): void
    {
        $this->authorizeTo('can update app');

        try {
            dispatch(new RunAppUpdate);
        } catch (Exception $e) {
            report($e);
            $this->toastError(__('Failed to update the app').': '.$e->getMessage());
        }
    }

    public function restoreApp(AppUpdateService $appUpdateService): void
    {
        $this->authorizeTo('can restore app');

        try {
            $appUpdateService->restoreApp();
            $this->toast(__('App restored successfully'));
        } catch (Exception $e) {
            report($e);
            $this->toastError(__('Failed to restore the app').': '.$e->getMessage());
        }
    }

    protected function previousVersionExists(): bool
    {
        $files = glob(storage_path('app/backups').'/*.zip') ?: [];

        if ($files === []) {
            return false;
        }

        usort($files, fn (string $a, string $b): int => filemtime($b) - filemtime($a));

        return file_exists($files[0]);
    }

    public function render()
    {
        return view('livewire.app.settings.update')->title(__('Software Update'));
    }
}
