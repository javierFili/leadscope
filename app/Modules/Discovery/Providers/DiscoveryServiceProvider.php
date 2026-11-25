<?php

namespace App\Modules\Discovery\Providers;

use App\Modules\Core\Providers\ModuleServiceProvider;
use App\Modules\Core\Support\SharedPropsRegistry;
use App\Modules\Discovery\Application\Services\DiscoveryProgressService;
use App\Modules\Discovery\Console\PurgeExpiredCandidatesCommand;
use App\Modules\Discovery\Domain\Models\DiscoveryRun;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Route;

class DiscoveryServiceProvider extends ModuleServiceProvider
{
    protected function moduleName(): string
    {
        return 'Discovery';
    }

    protected function bootModule(): void
    {
        Route::bind('run', fn (string $value) => DiscoveryRun::where('uuid', $value)->firstOrFail());
        // Top-bar "N searches in progress" indicator: initial state on every page (then polled by the browser).
        $this->app->make(SharedPropsRegistry::class)->add('activeDiscoveries', fn () => Auth::user()?->hasPermission('discovery.view')
            ? $this->app->make(DiscoveryProgressService::class)->active()
            : []);

        if ($this->app->runningInConsole()) {
            $this->commands([PurgeExpiredCandidatesCommand::class]);
        }
        $this->callAfterResolving(Schedule::class, function (Schedule $schedule) {
            $schedule->command('discovery:purge-expired-candidates')->dailyAt('03:30')->withoutOverlapping();
        });
    }
}
