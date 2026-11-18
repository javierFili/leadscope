<?php

namespace App\Modules\Core\Providers;

use App\Modules\Core\Application\Services\ActivityLogger;
use App\Modules\Core\Application\Services\AuditLogger;
use App\Modules\Core\Application\Services\PermissionRegistry;
use App\Modules\Core\Application\Services\ProcessTracker;
use App\Modules\Core\Console\ResetLeadDataCommand;
use App\Modules\Core\Domain\Contracts\HasPermissions;
use App\Modules\Core\Support\CorrelationContext;
use App\Modules\Core\Support\SharedPropsRegistry;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Http\Request;
use Illuminate\Queue\Events\JobFailed;
use Illuminate\Queue\Events\JobProcessed;
use Illuminate\Queue\Events\JobProcessing;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\RateLimiter;

class CoreServiceProvider extends ModuleServiceProvider
{
    protected function moduleName(): string
    {
        return 'Core';
    }

    protected function registerModule(): void
    {
        $this->app->singleton(CorrelationContext::class);
        $this->app->singleton(SharedPropsRegistry::class);
        $this->app->singleton(PermissionRegistry::class, fn () => new PermissionRegistry(config('permissions')));
        $this->app->singleton(ActivityLogger::class);
        $this->app->singleton(AuditLogger::class);
        $this->app->singleton(ProcessTracker::class);
    }

    protected function bootModule(): void
    {
        if ($this->app->runningInConsole()) {
            $this->commands([ResetLeadDataCommand::class]);
        }

        // Module factories: App\Modules\X\Domain\Models\Y <-> App\Modules\X\Database\Factories\YFactory
        Factory::guessFactoryNamesUsing(function (string $model): string {
            if (str_contains($model, '\\Domain\\Models\\')) {
                return str_replace('\\Domain\\Models\\', '\\Database\\Factories\\', $model).'Factory';
            }

            return 'Database\\Factories\\'.class_basename($model).'Factory';
        });

        $permissions = $this->app->make(PermissionRegistry::class);

        foreach ($permissions->all() as $permission) {
            Gate::define($permission, fn ($user) => $user instanceof HasPermissions && $user->hasPermission($permission));
        }

        RateLimiter::for('api-v1', fn (Request $request) => Limit::perMinute(240)->by($request->user()?->id ?: $request->ip()));
        RateLimiter::for('login', fn (Request $request) => Limit::perMinute(5)->by(strtolower((string) $request->input('email')).'|'.$request->ip()));
        RateLimiter::for('expensive-actions', fn (Request $request) => Limit::perMinute(30)->by($request->user()?->id ?: $request->ip()));

        // Queue observability: technical log of every job execution.
        Event::listen(JobProcessing::class, fn (JobProcessing $e) => Log::channel('queue')->info('job.processing', [
            'job' => $e->job->resolveName(), 'queue' => $e->job->getQueue(), 'attempt' => $e->job->attempts(),
        ]));
        Event::listen(JobProcessed::class, fn (JobProcessed $e) => Log::channel('queue')->info('job.processed', [
            'job' => $e->job->resolveName(), 'queue' => $e->job->getQueue(),
        ]));
        Event::listen(JobFailed::class, fn (JobFailed $e) => Log::channel('queue')->error('job.failed', [
            'job' => $e->job->resolveName(), 'queue' => $e->job->getQueue(), 'error' => $e->exception->getMessage(),
        ]));
    }
}
