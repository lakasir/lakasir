<?php

use App\Livewire\App\Pos\Success;
use Symfony\Component\Process\Process;
use Tests\RefreshDatabaseWithTenant;

use function Pest\Laravel\get;

require_once __DIR__.'/helpers.php';

uses(RefreshDatabaseWithTenant::class);

/**
 * The service worker served by /app/sw.js, run in node with the network down and the success shell held in
 * its page cache: a success page offline must keep the URL of the sale (Livewire navigate takes a different
 * response URL as a redirect), and pos.js must find the sale when the URL carries the shell's placeholder.
 */
test('offline, every success page is served from the shell under its own URL and finds its sale', function () {
    $origin = 'https://shop.test';
    $shell = route('app.pos.success', ['record' => Success::SHELL], absolute: false);

    $process = new Process([
        'node',
        __DIR__.'/success-shell.mjs',
    ], base_path());
    $process->setInput(json_encode([
        'script' => get('/app/sw.js')->assertOk()->getContent(),
        'origin' => $origin,
        'shell' => Success::SHELL,
        'template' => route('app.pos.success', ['record' => '__REF__']),
        'pages' => [$origin.$shell => ['url' => $origin.$shell, 'body' => '<html>success shell</html>']],
    ]));
    $process->mustRun();
    $result = json_decode($process->getOutput(), true, 512, JSON_THROW_ON_ERROR);

    foreach ([
        'livewire',
        'reload',
    ] as $mode) {
        expect($result[$mode]['body'])->toBe('<html>success shell</html>', $mode)
            ->and($result[$mode]['status'])->toBe(200, $mode)
            ->and($result[$mode]['redirected'])->toBeFalse($mode)
            ->and($result[$mode]['url'])->not->toBe($origin.$shell, $mode);
    }

    expect($result['references'])->toBe([
        'fromUrl' => 'abc-123',
        'shell' => 'last-1',
        'empty' => 'last-1',
        'other' => 'last-1',
        'nothing' => null,
    ]);
});

test('the cashier options name the success shell record', function () {
    offlineLaneActingAs();

    expect(Livewire\Livewire::test(Success::class, ['record' => 'abc-123'])->instance()->posOptions()['successShell'])->toBe(Success::SHELL);
});
