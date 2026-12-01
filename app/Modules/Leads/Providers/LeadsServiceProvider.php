<?php

namespace App\Modules\Leads\Providers;

use App\Modules\Core\Providers\ModuleServiceProvider;
use App\Modules\Core\Support\SharedPropsRegistry;
use App\Modules\Leads\Application\Services\CompanyQuery;
use App\Modules\Leads\Console\BackfillContactProvenanceCommand;
use App\Modules\Leads\Console\BackfillTaxIdsCommand;
use App\Modules\Leads\Console\EnforceContactRetentionCommand;
use App\Modules\Leads\Console\EnforceSourceRetentionCommand;
use App\Modules\Leads\Domain\Models\Company;
use App\Modules\Leads\Domain\Models\CompanyPerson;
use App\Modules\Leads\Policies\CompanyPolicy;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Route;

class LeadsServiceProvider extends ModuleServiceProvider
{
    protected array $policies = [Company::class => CompanyPolicy::class];

    protected function moduleName(): string
    {
        return 'Leads';
    }

    protected function bootModule(): void
    {
        Route::bind('person', fn (string $v) => CompanyPerson::where('uuid', $v)->firstOrFail());

        $this->app->make(SharedPropsRegistry::class)->addNavCounter(function () {
            $user = Auth::user();
            if (! $user?->hasPermission('leads.view')) {
                return [];
            }
            $counts = app(CompanyQuery::class)->presetCounts($user);

            return ['all' => $counts['all'], 'new' => $counts['new'], 'pending' => $counts['pending'], 'emailed' => $counts['emailed'], 'favorites' => $counts['favorites']];
        });

        if ($this->app->runningInConsole()) {
            $this->commands([EnforceSourceRetentionCommand::class, BackfillContactProvenanceCommand::class, EnforceContactRetentionCommand::class, BackfillTaxIdsCommand::class]);
        }

        $this->callAfterResolving(Schedule::class, function (Schedule $schedule) {
            $schedule->command('leads:enforce-source-retention')->dailyAt('03:15')->withoutOverlapping();
            $schedule->command('leads:enforce-contact-retention')->dailyAt('03:20')->withoutOverlapping();
        });
    }
}
