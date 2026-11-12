<?php

namespace App\Modules\Core\Providers;

use Illuminate\Support\ServiceProvider;
use InvalidArgumentException;

/**
 * Registers every module provider listed in config/modules.php.
 * This is the only framework-level hook needed to add a module.
 */
class ModuleRegistryServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        foreach (config('modules.providers', []) as $provider) {
            if (! is_subclass_of($provider, ModuleServiceProvider::class)) {
                throw new InvalidArgumentException("[$provider] must extend ".ModuleServiceProvider::class);
            }
            $this->app->register($provider);
        }
    }
}
