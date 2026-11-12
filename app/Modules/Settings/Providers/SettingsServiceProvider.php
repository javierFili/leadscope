<?php

namespace App\Modules\Settings\Providers;

use App\Modules\Core\Providers\ModuleServiceProvider;
use App\Modules\Settings\Application\SettingsRepository;

class SettingsServiceProvider extends ModuleServiceProvider
{
    protected function moduleName(): string
    {
        return 'Settings';
    }

    protected function registerModule(): void
    {
        require_once $this->modulePath('helpers.php');
        $this->app->singleton(SettingsRepository::class);
    }
}
