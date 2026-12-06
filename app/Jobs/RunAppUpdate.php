<?php

namespace App\Jobs;

use App\Services\AppUpdateService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Cache;

class RunAppUpdate implements ShouldQueue
{
    use InteractsWithQueue, Queueable, SerializesModels;

    public string $logKey;

    public $timeout = 800;

    public $tries = 3;

    public function __construct()
    {
        $this->logKey = 'update:progress';
    }

    public function handle(): void
    {
        if (function_exists('set_time_limit')) {
            @set_time_limit(0);
        }

        $appendLog = function (string $line) {
            $logKey = $this->logKey;
            Cache::put($logKey, Cache::get($logKey, '').$line."\n", 3600);
        };

        $stage = 'starting';

        try {
            $appUpdateService = new AppUpdateService($appendLog);

            $stage = 'backup';
            $appendLog('📦 Stage: '.$stage);
            $appUpdateService->backupApp();

            $stage = 'download and install';
            $appendLog('⬇️ Stage: '.$stage);
            $appUpdateService->update();
        } catch (\Throwable $e) {
            $appendLog('❌ Update failed during '.$stage.': '.$e->getMessage());
        }
    }
}
