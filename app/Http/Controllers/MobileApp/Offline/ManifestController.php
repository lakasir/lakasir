<?php

namespace App\Http\Controllers\MobileApp\Offline;

use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;

/**
 * GET /app/manifest.webmanifest: the installable mobile app, its own manifest next to
 * the /member one (laravelpwa). Starts on the cashier, scoped to /app/.
 */
class ManifestController extends Controller
{
    public function __invoke(): JsonResponse
    {
        $config = (array) config('laravelpwa.manifest', []);

        return response()->json([
            'id' => ServiceWorkerController::SCOPE,
            'name' => (string) ($config['name'] ?? config('app.name')),
            'short_name' => (string) ($config['short_name'] ?? config('app.name')),
            'description' => __('Lakasir cashier'),
            'start_url' => route('app.pos', absolute: false),
            'scope' => ServiceWorkerController::SCOPE,
            'display' => 'standalone',
            'orientation' => 'any',
            'background_color' => '#ffffff',
            'theme_color' => '#ff6600',
            'icons' => collect((array) ($config['icons'] ?? []))
                ->map(fn (array $icon, string $size): array => [
                    'src' => $icon['path'],
                    'sizes' => $size,
                    'type' => 'image/png',
                    'purpose' => $icon['purpose'] ?? 'any',
                ])
                ->values()
                ->all(),
        ])
            ->header('Content-Type', 'application/manifest+json')
            ->header('Cache-Control', 'no-cache');
    }
}
