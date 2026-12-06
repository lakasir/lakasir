<?php

use Illuminate\Support\Arr;

function translationKeysInSource(string ...$directories): array
{
    $keys = [];

    foreach ($directories as $directory) {
        $files = new RecursiveIteratorIterator(
            new RecursiveDirectoryIterator(base_path($directory), FilesystemIterator::SKIP_DOTS)
        );

        foreach ($files as $file) {
            if (! preg_match('/\.php$/', $file->getPathname())) {
                continue;
            }

            preg_match_all(
                '/(?:__|@lang)\s*\(\s*([\'"])((?:\\\\.|(?!\1).)*)\1/s',
                file_get_contents($file->getPathname()),
                $matches,
                PREG_SET_ORDER
            );

            foreach ($matches as $match) {
                $key = $match[1] === "'"
                    ? str_replace(['\\\\', "\\'"], ['\\', "'"], $match[2])
                    : stripcslashes($match[2]);

                if (! str_contains($key, '::') && ! preg_match('/^(auth|validation|pagination|passwords|notifications)\./', $key)) {
                    $keys[$key] = true;
                }
            }
        }
    }

    $keys = array_keys($keys);
    sort($keys);

    return $keys;
}

test('every translation key used in the source exists in lang/en.json', function () {
    $translations = json_decode(file_get_contents(lang_path('en.json')), true, 512, JSON_THROW_ON_ERROR);

    $missing = array_values(array_diff(translationKeysInSource('app', 'resources'), array_keys($translations)));

    expect($missing)->toBe([]);
});

/**
 * A module ships its own lang files under its namespace, so a key that is
 * neither in the module nor in the app's JSON renders in English forever.
 */
test('every translation key used in an installed module resolves', function () {
    $json = json_decode(file_get_contents(lang_path('en.json')), true, 512, JSON_THROW_ON_ERROR);

    $inApp = function (string $key) use ($json): bool {
        if (array_key_exists($key, $json)) {
            return true;
        }

        $segments = explode('.', $key);
        $file = lang_path("en/{$segments[0]}.php");

        return count($segments) > 1 && is_file($file)
            ? Arr::has(require $file, implode('.', array_slice($segments, 1)))
            : false;
    };

    $missing = [];

    foreach (glob(base_path('modules').'/*', GLOB_ONLYDIR) ?: [] as $path) {
        $module = basename($path);
        $directories = array_values(array_filter(
            ['modules/'.$module.'/src', 'modules/'.$module.'/resources'],
            fn (string $directory) => is_dir(base_path($directory)),
        ));

        $own = [];

        foreach (glob($path.'/lang/*/app.php') ?: [] as $file) {
            $own[basename(dirname($file))] = require $file;
        }

        foreach (translationKeysInSource(...$directories) as $key) {
            if (str_starts_with($key, $module.'::')) {
                $ownKey = str($key)->after('::')->value();

                foreach ($own as $locale => $lines) {
                    if (! Arr::has($lines, $ownKey)) {
                        $missing[] = "{$module} lang/{$locale}/app.php: {$ownKey}";
                    }
                }

                continue;
            }

            if (! $inApp($key)) {
                $missing[] = "lang/en: {$key} (used by {$module})";
            }
        }
    }

    expect($missing)->toBe([]);
});

test('no translation file declares the same key twice', function () {
    $duplicates = [];

    foreach (glob(lang_path('*.json')) as $file) {
        preg_match_all('/^[ \t]*"((?:\\\\.|[^"\\\\])*)"\s*:/m', file_get_contents($file), $matches);

        foreach (array_filter(array_count_values($matches[1]), fn (int $count) => $count > 1) as $key => $count) {
            $duplicates[] = basename($file).': '.$key;
        }
    }

    expect($duplicates)->toBe([]);
});
