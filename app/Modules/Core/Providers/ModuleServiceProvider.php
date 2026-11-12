<?php

namespace App\Modules\Core\Providers;

use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\ServiceProvider;

/**
 * Base provider for every module.
 *
 * Conventions discovered automatically (all optional):
 *  - Database/Migrations           → loadMigrationsFrom()
 *  - Presentation/Routes/web.php   → loaded inside the "web" middleware group
 *  - Presentation/Routes/api.php   → loaded under /api/v1 with web+auth middleware (session auth, CSRF)
 *  - Presentation/Views            → views namespace "<module-slug>::"
 *  - $policies                     → Gate::policy() registrations
 */
abstract class ModuleServiceProvider extends ServiceProvider
{
    /** @var array<class-string, class-string> */
    protected array $policies = [];

    abstract protected function moduleName(): string;

    protected function registerModule(): void {}

    protected function bootModule(): void {}

    final public function register(): void
    {
        $this->registerModule();
    }

    final public function boot(): void
    {
        $migrations = $this->modulePath('Database/Migrations');
        if (is_dir($migrations)) {
            $this->loadMigrationsFrom($migrations);
        }

        $views = $this->modulePath('Presentation/Views');
        if (is_dir($views)) {
            $this->loadViewsFrom($views, $this->moduleSlug());
        }

        foreach ($this->policies as $model => $policy) {
            Gate::policy($model, $policy);
        }

        $this->loadModuleRoutes();
        $this->bootModule();
    }

    protected function modulePath(string $path = ''): string
    {
        return app_path('Modules/'.$this->moduleName().($path !== '' ? '/'.$path : ''));
    }

    protected function moduleSlug(): string
    {
        return strtolower(preg_replace('/(?<!^)[A-Z]/', '-$0', $this->moduleName()));
    }

    private function loadModuleRoutes(): void
    {
        if ($this->app->routesAreCached()) {
            return;
        }

        $web = $this->modulePath('Presentation/Routes/web.php');
        if (is_file($web)) {
            Route::middleware('web')->group($web);
        }

        $api = $this->modulePath('Presentation/Routes/api.php');
        if (is_file($api)) {
            Route::middleware(['web', 'auth', 'throttle:api-v1'])
                ->prefix('api/v1')
                ->name('api.')
                ->group($api);
        }
    }
}
