<?php

namespace App\Http\Controllers\MobileApp\Offline;

use App\Http\Controllers\Controller;
use App\Livewire\App\Pos\Success;
use Illuminate\Http\Response;

/**
 * GET /app/sw.js: the service worker of the mobile app, scoped to /app/. Its precache
 * list is read from the Vite manifest (the mobile entries and their fonts), so a deploy
 * that changes the assets gets a new cache name and an unchanged build keeps its cache.
 * The cashier pages, the cash in / out page (and one success page shell for any sale) are cached for offline use.
 * The /member worker (/serviceworker.js, scope /) is not touched.
 */
class ServiceWorkerController extends Controller
{
    public const SCOPE = '/app/';

    private const ENTRIES = [
        'resources/js/mobile.js',
        'resources/css/mobile.css',
    ];

    public function __invoke(): Response
    {
        $assets = $this->buildAssets();
        $shell = [
            route('app.offline.page', absolute: false),
            route('app.offline.manifest', absolute: false),
            '/js/app/printer.js',
            '/images/icons/icon-192x192.png',
            '/images/icons/icon-512x512.png',
            '/favicon.ico',
        ];

        return response()
            ->view('mobile.offline.sw', [
                'precache' => [...$shell, ...$assets],
                'buildId' => substr(sha1(implode('|', [
                    ...$shell,
                    ...$assets,
                ])), 0, 12),
                'offlineUrl' => route('app.offline.page', absolute: false),
                'posUrl' => route('app.pos', absolute: false),
                'pageUrls' => [
                    route('app.pos', absolute: false),
                    route('app.pos.cart', absolute: false),
                    route('app.pos.payment', absolute: false),
                    route('app.shift.movement', absolute: false),
                ],
                'successPrefix' => str(route('app.pos.success', ['record' => 'x'], absolute: false))->beforeLast('x')->toString(),
                'successShell' => route('app.pos.success', ['record' => Success::SHELL], absolute: false),
                'syncUrl' => route('app.offline.sync', absolute: false),
                'cashUrl' => route('app.offline.cash-movements', absolute: false),
                'checkoutUrl' => route('app.pos.checkout', absolute: false),
                'outboxRules' => str_replace('export const ', 'const ', (string) file_get_contents(resource_path('js/mobile/offline/outbox.js'))),
                'logoutUrl' => route('app.logout', absolute: false),
                'scope' => self::SCOPE,
            ])
            ->header('Content-Type', 'application/javascript; charset=utf-8')
            ->header('Service-Worker-Allowed', self::SCOPE)
            ->header('Cache-Control', 'no-cache');
    }

    /**
     * @return list<string>
     */
    private function buildAssets(): array
    {
        $path = public_path('build/manifest.json');
        $manifest = is_file($path) ? (array) json_decode((string) file_get_contents($path), true) : [];
        $files = [];
        $pending = self::ENTRIES;
        $seen = [];

        while ($pending !== []) {
            $key = array_shift($pending);
            if (isset($seen[$key]) || ! isset($manifest[$key])) {
                continue;
            }
            $seen[$key] = true;
            $entry = $manifest[$key];
            $files[] = $entry['file'] ?? null;
            array_push($files, ...($entry['css'] ?? []));
            array_push($files, ...array_filter($entry['assets'] ?? [], fn (string $file): bool => ! str_ends_with($file, '.woff')));
            array_push($pending, ...($entry['imports'] ?? []));
        }

        return collect($files)
            ->filter()
            ->unique()
            ->sort()
            ->map(fn (string $file): string => '/build/'.$file)
            ->values()
            ->all();
    }
}
