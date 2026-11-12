<?php

namespace App\Modules\WebsiteAnalysis\Listeners;

use App\Modules\Core\Domain\Exceptions\BusinessRuleException;
use App\Modules\Discovery\Events\DiscoveryCompleted;
use App\Modules\Leads\Domain\Models\Company;
use App\Modules\WebsiteAnalysis\Application\Services\WebsiteAnalysisService;

/** Optional automation (Settings > Discovery): analyze websites of newly created companies. */
class AnalyzeNewlyDiscoveredCompanies
{
    public function __construct(private readonly WebsiteAnalysisService $service) {}

    public function handle(DiscoveryCompleted $event): void
    {
        if (! settings('discovery.auto_analyze_new_companies', false) || ! $event->createdCompanyIds) {
            return;
        }
        Company::query()->whereIn('id', $event->createdCompanyIds)->whereNotNull('website')->each(function (Company $company) {
            try {
                $this->service->request($company);
            } catch (BusinessRuleException) {
                // not configured / already running: skip silently, visible in the company file
            }
        });
    }
}
