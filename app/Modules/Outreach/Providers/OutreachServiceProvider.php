<?php

namespace App\Modules\Outreach\Providers;

use App\Modules\Core\Providers\ModuleServiceProvider;
use App\Modules\Core\Support\SharedPropsRegistry;
use App\Modules\Outreach\Domain\Enums\EmailStatus;
use App\Modules\Outreach\Domain\Models\EmailDelivery;
use App\Modules\Outreach\Domain\Models\EmailDraft;
use App\Modules\Outreach\Domain\Models\EmailTemplate;
use App\Modules\Outreach\Jobs\RetryFailedEmailJob;
use App\Modules\Outreach\Policies\EmailDraftPolicy;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Route;

class OutreachServiceProvider extends ModuleServiceProvider
{
    protected array $policies = [EmailDraft::class => EmailDraftPolicy::class];

    protected function moduleName(): string
    {
        return 'Outreach';
    }

    protected function bootModule(): void
    {
        Route::bind('draft', fn (string $v) => EmailDraft::where('uuid', $v)->firstOrFail());
        Route::bind('template', fn (string $v) => EmailTemplate::where('uuid', $v)->firstOrFail());
        Route::bind('delivery', fn (string $v) => EmailDelivery::where('uuid', $v)->firstOrFail());

        $this->app->make(SharedPropsRegistry::class)->addNavCounter(fn () => Auth::user()?->hasPermission('emails.view')
            ? ['review' => EmailDraft::where('status', EmailStatus::PendingReview)->count()]
            : []);

        $this->callAfterResolving(Schedule::class, function (Schedule $schedule) {
            $schedule->job(new RetryFailedEmailJob, 'emails')->hourly()->withoutOverlapping();
        });
    }
}
