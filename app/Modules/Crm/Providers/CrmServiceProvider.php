<?php

namespace App\Modules\Crm\Providers;

use App\Modules\Core\Providers\ModuleServiceProvider;
use App\Modules\Core\Support\SharedPropsRegistry;
use App\Modules\Crm\Console\BackfillDealsCommand;
use App\Modules\Crm\Domain\Models\CrmActivity;
use App\Modules\Crm\Domain\Models\Deal;
use App\Modules\Crm\Domain\Models\Meeting;
use App\Modules\Crm\Domain\Models\Proposal;
use App\Modules\Crm\Listeners\RecordSentEmail;
use App\Modules\Crm\Listeners\SuggestApprovedStage;
use App\Modules\Crm\Policies\DealPolicy;
use App\Modules\Crm\Presentation\Http\Controllers\CrmPageController;
use App\Modules\Outreach\Events\EmailApproved;
use App\Modules\Outreach\Events\EmailDeliveryEvent;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Route;

/** Deals, pipeline stages, activities, meetings, proposals and communications (LeadScope 2.0, phase 1). */
class CrmServiceProvider extends ModuleServiceProvider
{
    protected array $policies = [Deal::class => DealPolicy::class];

    protected function moduleName(): string
    {
        return 'Crm';
    }

    protected function bootModule(): void
    {
        Route::bind('deal', fn (string $v) => Deal::where('uuid', $v)->firstOrFail());
        Route::bind('activity', fn (string $v) => CrmActivity::where('uuid', $v)->firstOrFail());
        Route::bind('meeting', fn (string $v) => Meeting::where('uuid', $v)->firstOrFail());
        Route::bind('proposal', fn (string $v) => Proposal::where('uuid', $v)->firstOrFail());

        // Crm listens to Outreach; Outreach never depends on Crm.
        Event::listen(EmailDeliveryEvent::class, RecordSentEmail::class);
        Event::listen(EmailApproved::class, SuggestApprovedStage::class);

        // The lead page shows the CRM tab without Leads depending on Crm: options are a lazily shared prop.
        $this->app->make(SharedPropsRegistry::class)->add('crmOptions', fn () => request()->routeIs('leads.show') && Auth::user()?->hasPermission('crm.view') ? CrmPageController::options() : null);

        if ($this->app->runningInConsole()) {
            $this->commands([BackfillDealsCommand::class]);
        }
    }
}
