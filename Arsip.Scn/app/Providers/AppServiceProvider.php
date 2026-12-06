<?php

namespace App\Providers;

use App\Services\DatabasePortableService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void {}

    public function boot(): void
    {
        // langsung pakai mode db yang terakhir dipilih (mysql/sqlite) tanpa perlu restart server
        if (! $this->app->runningUnitTests()) {
            $active = DatabasePortableService::readActiveDriverFile();
            if ($active !== null) {
                config(['database.default' => $active]);
            }
            if (config('database.default') === 'sqlite') {
                $dbPath = (string) config('database.connections.sqlite.database');
                $needsInit = ! is_file($dbPath) || filesize($dbPath) === 0;
                if (! $needsInit) {
                    $hasAdmin = DB::connection('sqlite')->selectOne(
                        "SELECT 1 FROM sqlite_master WHERE type = 'table' AND name = 'admin' LIMIT 1"
                    );
                    $needsInit = $hasAdmin === null;
                }
                if ($needsInit) {
                    $this->app->make(DatabasePortableService::class)->ensureSqliteReady();
                }
            }
        }
    }
}
