<?php

namespace App\Modules\WebsiteAnalysis\Providers;

use App\Modules\Core\Providers\ModuleServiceProvider;
use App\Modules\Discovery\Events\DiscoveryCompleted;
use App\Modules\WebsiteAnalysis\Domain\Contracts\DnsResolver;
use App\Modules\WebsiteAnalysis\Domain\Models\WebsiteAnalysis;
use App\Modules\WebsiteAnalysis\Infrastructure\SystemDnsResolver;
use App\Modules\WebsiteAnalysis\Listeners\AnalyzeNewlyDiscoveredCompanies;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Route;

class WebsiteAnalysisServiceProvider extends ModuleServiceProvider
{
    protected function moduleName(): string
    {
        return 'WebsiteAnalysis';
    }

    protected function registerModule(): void
    {
        $this->app->bind(DnsResolver::class, SystemDnsResolver::class);
    }

    protected function bootModule(): void
    {
        foreach (['analysis', 'before', 'after'] as $param) {
            Route::bind($param, fn (string $v) => WebsiteAnalysis::where('uuid', $v)->firstOrFail());
        }
        Event::listen(DiscoveryCompleted::class, AnalyzeNewlyDiscoveredCompanies::class);
    }
}
