<?php

namespace App\Services;

use InvalidArgumentException;

final class UpdateArchiveLayout
{
    private function __construct(
        private readonly string $appSource,
        private readonly ?string $publicSource,
    ) {}

    public static function detect(string $extractedPath): self
    {
        $appSource = $extractedPath.'/lakasir_app';
        $publicSource = $extractedPath.'/public_html';

        if (is_dir($appSource) && is_dir($publicSource)) {
            return new self($appSource, $publicSource);
        }

        return new self($extractedPath, null);
    }

    public function isShared(): bool
    {
        return $this->publicSource !== null;
    }

    public function appSource(): string
    {
        return $this->appSource;
    }

    public function publicSource(): ?string
    {
        return $this->publicSource;
    }

    public function assertMatchesInstall(string $publicPath): void
    {
        if ($this->isShared() && $publicPath === '') {
            throw new InvalidArgumentException(
                'This is the shared-hosting archive. Extract it and upload lakasir_app/ and public_html/ '
                .'manually, or set PUBLIC_PATH in .env so the in-app updater knows where the docroot is.'
            );
        }

        if (! $this->isShared() && $publicPath !== '') {
            throw new InvalidArgumentException(
                'This is the standard archive, but this install declares PUBLIC_PATH. '
                .'The shared-hosting archive is the one this install can update from.'
            );
        }
    }
}
