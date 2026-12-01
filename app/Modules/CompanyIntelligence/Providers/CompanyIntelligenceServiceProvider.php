<?php

namespace App\Modules\CompanyIntelligence\Providers;

use App\Modules\Assessments\Events\AssessmentCompleted;
use App\Modules\CompanyIntelligence\Application\EloquentCompanyFactReader;
use App\Modules\CompanyIntelligence\Console\PurgeExpiredFactsCommand;
use App\Modules\CompanyIntelligence\Console\RebuildFactsCommand;
use App\Modules\CompanyIntelligence\Domain\Contracts\CompanyFactReader;
use App\Modules\CompanyIntelligence\Domain\Models\CompanyFact;
use App\Modules\CompanyIntelligence\Listeners\RecordFactsFromAssessment;
use App\Modules\CompanyIntelligence\Listeners\RecordFactsFromDiscovery;
use App\Modules\Core\Providers\ModuleServiceProvider;
use App\Modules\Discovery\Events\DiscoveryCompleted;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Route;

/** Facts about companies with evidence, source, date, confidence and type (LeadScope 2.0, phase 2). */
class CompanyIntelligenceServiceProvider extends ModuleServiceProvider
{
    protected function moduleName(): string
    {
        return 'CompanyIntelligence';
    }

    protected function registerModule(): void
    {
        $this->app->bind(CompanyFactReader::class, EloquentCompanyFactReader::class);
    }

    protected function bootModule(): void
    {
        Route::bind('fact', fn (string $v) => CompanyFact::findOrFail($v));
        Event::listen(AssessmentCompleted::class, RecordFactsFromAssessment::class);
        Event::listen(DiscoveryCompleted::class, RecordFactsFromDiscovery::class);

        if ($this->app->runningInConsole()) {
            $this->commands([RebuildFactsCommand::class, PurgeExpiredFactsCommand::class]);
        }
        $this->callAfterResolving(Schedule::class, fn (Schedule $s) => $s->command('intelligence:expire-facts')->dailyAt('03:45')->withoutOverlapping());
    }
}
