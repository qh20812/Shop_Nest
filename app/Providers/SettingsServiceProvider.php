<?php

namespace App\Providers;

use App\Services\SettingsService;
use Illuminate\Support\ServiceProvider;

class SettingsServiceProvider extends ServiceProvider
{
    /**
     * Apply the database settings on top of the file config before any
     * controller or service reads config(). Missing tables are tolerated so
     * migrations, fresh installs and the health check keep working.
     */
    public function boot(): void
    {
        SettingsService::applyToConfig();
    }
}
