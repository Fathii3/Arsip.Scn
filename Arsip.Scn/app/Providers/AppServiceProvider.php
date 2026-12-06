<?php

namespace App\Providers;

use App\Services\DatabasePortableService;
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
        }
    }
}
