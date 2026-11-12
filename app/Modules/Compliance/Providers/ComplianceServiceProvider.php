<?php

namespace App\Modules\Compliance\Providers;

use App\Modules\Compliance\Application\CommunicationEligibilityService;
use App\Modules\Compliance\Domain\Contracts\CommunicationEligibilityInterface;
use App\Modules\Compliance\Domain\Models\ConsentRecord;
use App\Modules\Compliance\Domain\Models\SuppressionEntry;
use App\Modules\Core\Providers\ModuleServiceProvider;
use Illuminate\Support\Facades\Route;

class ComplianceServiceProvider extends ModuleServiceProvider
{
    protected function moduleName(): string
    {
        return 'Compliance';
    }

    protected function registerModule(): void
    {
        $this->app->bind(CommunicationEligibilityInterface::class, CommunicationEligibilityService::class);
    }

    protected function bootModule(): void
    {
        Route::bind('consent', fn (string $v) => ConsentRecord::where('uuid', $v)->firstOrFail());
        Route::bind('entry', fn (string $v) => SuppressionEntry::findOrFail($v));
    }
}
