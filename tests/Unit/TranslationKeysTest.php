<?php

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

    foreach (glob(lang_path('app/*/en.json')) ?: [] as $file) {
        $translations += json_decode(file_get_contents($file), true, 512, JSON_THROW_ON_ERROR);
    }

    $missing = array_values(array_diff(translationKeysInSource('app', 'resources'), array_keys($translations)));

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
