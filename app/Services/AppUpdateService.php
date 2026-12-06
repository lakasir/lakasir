<?php

namespace App\Services;

use Exception;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Http;
use Symfony\Component\Finder\Finder;
use Symfony\Component\Process\Process;
use ZipArchive;

use function Laravel\Prompts\info;
use function Laravel\Prompts\progress;

class AppUpdateService
{
    private ?string $url;

    private ?array $artisanAfterUpdate;

    private ?array $artisanAfterRestore;

    private ?array $commandsAfterUpdate;

    /** @var callable|null */
    private $logger = null;

    public function __construct(?callable $logger = null)
    {
        $this->url = config('updater.url');

        $this->artisanAfterUpdate = config('updater.artisan_after_update') ?? [];

        $this->artisanAfterRestore = config('updater.artisan_after_restore') ?? [];

        $this->commandsAfterUpdate = config('updater.commands_after_update') ?? [];

        $this->logger = $logger;
    }

    public function update()
    {
        $logger = $this->logger;
        $log = fn ($text) => $logger ? $logger($text) : info($text);

        $log('🔍 Checking for updates...');
        $currentVersion = app(UpdateChecker::class)->getCurrentVersion();

        $response = Http::get($this->url);

        if (! $response->ok()) {
            throw new Exception('Failed to fetch update information.');
        }

        $latest = $response->json();
        $latestVersion = ltrim((string) ($latest['tag_name'] ?? ''), 'v');

        $log('📦 Current version: '.$currentVersion);
        $log('📦 Latest version: '.$latestVersion);

        if (version_compare($latestVersion, $currentVersion, '<=')) {
            $log('✅ You are already on the latest version.');

            return;
        }

        $shared = $this->isSharedInstall();
        $asset = $this->resolveAsset($latest['assets'] ?? [], $shared);

        if ($asset === null) {
            throw new Exception(
                'No '.($shared ? 'shared-hosting ' : '').'update archive found in the latest release.'
            );
        }

        if (! class_exists(ZipArchive::class)) {
            throw new Exception('The PHP zip extension (ext-zip) is required to install updates.');
        }

        $log('🚀 Updating from v'.$currentVersion.' to v'.$latestVersion.'...');

        $zipUrl = (string) $asset['browser_download_url'];
        $zipSize = (int) $asset['size'];
        $zipPath = storage_path('app/update.zip');

        $this->download($zipUrl, $zipPath, $zipSize, $log);

        $expectedDigest = (string) ($asset['digest'] ?? '');

        if (! $this->digestMatches($zipPath, $expectedDigest)) {
            unlink($zipPath);

            throw new Exception('❌ The update archive does not match the published digest.');
        }

        $extractPath = storage_path('app/update');
        File::deleteDirectory($extractPath);
        File::ensureDirectoryExists($extractPath);

        try {
            $zip = new ZipArchive;
            if ($zip->open($zipPath) !== true) {
                throw new Exception('❌ Failed to extract zip.');
            }

            $log('☕ Extracting downloaded files...');
            $zip->extractTo($extractPath);
            $zip->close();

            $layout = UpdateArchiveLayout::detect($extractPath);
            $layout->assertMatchesInstall($this->publicPath());

            $this->copyFolder($layout->appSource(), base_path(), ['.env', 'storage'], $log);

            if ($layout->isShared()) {
                $this->installDocroot((string) $layout->publicSource(), $log);
            }
        } finally {
            $log('🗑️ Cleaning up...');
            File::deleteDirectory($extractPath);
            File::delete($zipPath);
        }

        foreach ($this->artisanAfterUpdate as $key => $command) {
            $this->runArtisanCommands($key, $command);
        }

        foreach ($this->commandsAfterUpdate as $command) {
            if (! $this->canRunShellCommands()) {
                $log('⏭️ Skipped command: '.$command.' (prebuilt assets shipped)');

                continue;
            }

            $log('💻 Running command: '.$command);
            exec($command);
        }

        file_put_contents(base_path('version.txt'), $latestVersion);

        $log("✅ Update to v$latestVersion completed.");
        Cache::forget('update:progress');
    }

    /**
     * @param  array<int, array<string, mixed>>  $assets
     * @return array<string, mixed>|null
     */
    public function resolveAsset(array $assets, bool $shared): ?array
    {
        $pattern = $shared
            ? '/^lakasir-v?\d+(?:\.\d+)*-shared-hosting\.zip$/i'
            : '/^lakasir-v?\d+(?:\.\d+)*\.zip$/i';

        foreach ($assets as $asset) {
            if (preg_match($pattern, (string) ($asset['name'] ?? '')) === 1) {
                return $asset;
            }
        }

        return null;
    }

    private function isSharedInstall(): bool
    {
        return $this->publicPath() !== '';
    }

    private function publicPath(): string
    {
        return trim((string) config('app.public_path'));
    }

    private function installDocroot(string $from, callable $log): void
    {
        $to = public_path();
        File::ensureDirectoryExists($to);

        foreach (['build', 'css', 'js'] as $directory) {
            File::deleteDirectory($to.'/'.$directory);
        }

        $this->copyFolder($from, $to, ['storage', 'tmp', '.htaccess'], $log);

        if (! File::exists($to.'/.htaccess') && File::exists($from.'/.htaccess')) {
            File::copy($from.'/.htaccess', $to.'/.htaccess');
        }
    }

    private function download(string $url, string $path, int $size, callable $log): void
    {
        $options = [
            'http' => [
                'header' => "User-Agent: LakasirAutoUpdater\r\n",
            ],
        ];

        $readStream = fopen($url, 'r', false, stream_context_create($options));
        if (! $readStream) {
            throw new Exception('Failed to open update ZIP stream.');
        }

        $writeStream = fopen($path, 'w');
        if (! $writeStream) {
            throw new Exception('Failed to create ZIP file.');
        }

        $chunkSize = 1024 * 512;

        $progress = progress(
            label: '📥 Downloading update...',
            steps: max($size, 1),
        );
        $progress->start();

        while (! feof($readStream)) {
            $buffer = fread($readStream, $chunkSize);
            fwrite($writeStream, $buffer);
            $progress->advance(strlen($buffer));
        }

        fclose($readStream);
        fclose($writeStream);

        $progress->finish();

        $log('✅ Download completed.');
    }

    private function digestMatches(string $path, string $digest): bool
    {
        if (preg_match('/^sha256:([a-f0-9]{64})$/i', $digest, $matches) !== 1) {
            return false;
        }

        return hash_equals(strtolower($matches[1]), hash_file('sha256', $path));
    }

    private function canRunShellCommands(): bool
    {
        if ($this->isSharedInstall()) {
            return false;
        }

        if (! function_exists('exec')) {
            return false;
        }

        $disabled = array_filter(array_map('trim', explode(',', (string) ini_get('disable_functions'))));

        if (in_array('exec', $disabled, true)) {
            return false;
        }

        try {
            (new Process(['npm', '--version']))->setTimeout(10)->run();
        } catch (\Throwable) {
            return false;
        }

        return true;
    }

    /**
     * @param  array<int, string>  $exclude
     */
    protected function copyFolder(string $from, string $to, array $exclude, callable $log): void
    {
        $log('📦 Copying files...');

        $files = Finder::create()
            ->files()
            ->ignoreDotFiles(false)
            ->in($from);

        foreach ($files as $file) {
            $relativePath = $file->getRelativePathname();

            foreach ($exclude as $skip) {
                if ($relativePath === $skip || str_starts_with($relativePath, $skip.'/')) {
                    continue 2;
                }
            }

            $destPath = $to.'/'.$relativePath;
            File::ensureDirectoryExists(dirname($destPath));
            File::copy($file->getPathname(), $destPath);
        }
    }

    public function backupApp()
    {
        $logger = $this->logger;
        $log = fn ($text) => $logger ? $logger($text) : info($text);
        $log('📦 Backing up app...');
        $currentVersion = app(UpdateChecker::class)->getCurrentVersion();
        $path = storage_path('app/backups/app-backup-'.$currentVersion.'.zip');
        $backupDir = dirname($path);
        if (! file_exists($backupDir)) {
            mkdir($backupDir, 0777, true);
        }

        if (! file_exists($path)) {
            touch($path);
        }

        $zip = new ZipArchive;
        if ($zip->open($path, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
            throw new Exception('Could not create backup zip file.');
        }

        $base = base_path();
        $exclude = ['vendor', 'node_modules', 'storage', '.git'];

        $files = new \RecursiveIteratorIterator(
            new \RecursiveDirectoryIterator($base, \FilesystemIterator::SKIP_DOTS),
            \RecursiveIteratorIterator::SELF_FIRST
        );

        foreach ($files as $file) {
            $filePath = $file->getRealPath();
            $relativePath = str_replace($base.DIRECTORY_SEPARATOR, '', $filePath);

            if (collect($exclude)->contains(fn ($dir) => str_starts_with($relativePath, $dir))) {
                continue;
            }

            if ($file->isDir()) {
                $zip->addEmptyDir($relativePath);
            } else {
                $zip->addFile($filePath, $relativePath);
            }
        }

        $zip->close();
        $log('✅ App backed up successfully');
    }

    public function restoreApp()
    {
        $backupDir = storage_path('app/backups');
        $files = File::files($backupDir);

        $latestBackup = collect($files)
            ->filter(fn ($file) => str_ends_with($file->getFilename(), '.zip'))
            ->sortByDesc(fn ($file) => $file->getMTime())
            ->first();

        if ($latestBackup) {
            $path = $latestBackup->getRealPath();
        } else {
            throw new Exception('No backup files found.');
        }

        $zip = new ZipArchive;
        if ($zip->open($path) !== true) {
            throw new Exception('Could not open backup zip file.');
        }

        $zip->extractTo(base_path());
        $zip->close();

        foreach ($this->artisanAfterRestore as $key => $command) {
            $this->runArtisanCommands($key, $command);
        }

        File::delete($path);
    }

    private function runArtisanCommands(mixed $key, mixed $command)
    {
        $logger = $this->logger;
        $log = fn ($text) => $logger ? $logger($text) : info($text);
        if (is_int($key)) {
            $log('💻 Running artisan command: '.$command);
            Artisan::call($command);
        }
        if (is_string($key)) {
            $log('💻 Running artisan command: '.$key);
            Artisan::call($key, $command);
        }
    }
}
