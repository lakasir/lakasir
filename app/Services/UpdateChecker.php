<?php

namespace App\Services;

use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Http;

class UpdateChecker
{
    private string $url;

    public function __construct()
    {
        $this->url = config('updater.url');
    }

    public function getCurrentVersion(): string
    {
        $versionPath = base_path('version.txt');

        if (! File::exists($versionPath)) {
            return '0.0.0';
        }

        $version = ltrim(trim((string) File::get($versionPath)), 'vV');

        if ($version === '' || strcasecmp($version, 'Development') === 0) {
            return '0.0.0';
        }

        return $version;
    }

    private function fetchAndCacheApiResponse(): ?array
    {
        return cache()->remember('api_response', now()->addMinutes(60 * 8), function () {
            $response = Http::get($this->url);

            if (! $response->ok()) {
                return null;
            }

            return $response->json();
        });
    }

    public function getLatestVersion(): ?string
    {
        $response = $this->fetchAndCacheApiResponse();

        return $response ? ltrim($response['tag_name'], 'v') : null;
    }

    public function isUpdateAvailable(): bool
    {
        $current = $this->getCurrentVersion();
        $latest = $this->getLatestVersion();

        return $latest && version_compare($latest, $current, '>');
    }

    public function getChangelog(): ?string
    {
        $response = $this->fetchAndCacheApiResponse();

        return $response ? $response['body'] : null;
    }

    public function getChangelogLines(): array
    {
        $response = $this->fetchAndCacheApiResponse();

        if (! $response) {
            return [];
        }

        $body = $response['body'];

        return array_filter(preg_split('/\r\n|\r|\n/', $body));
    }
}
