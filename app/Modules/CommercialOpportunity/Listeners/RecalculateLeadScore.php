<?php

namespace App\Modules\CommercialOpportunity\Listeners;

use App\Modules\CommercialOpportunity\Application\LeadScoreService;
use App\Modules\CommercialOpportunity\Events\OpportunityAnalysisCompleted;
use App\Modules\CompanyIntelligence\Events\CompanyFactsChanged;
use App\Modules\Leads\Domain\Models\Company;
use Illuminate\Support\Facades\Log;
use Throwable;

/** Facts or the Opportunity Score changed: recompute the Lead Score (cheap, local, no external calls). */
class RecalculateLeadScore
{
    public function __construct(private readonly LeadScoreService $scores) {}

    public function handle(CompanyFactsChanged|OpportunityAnalysisCompleted $event): void
    {
        $company = Company::find($event instanceof CompanyFactsChanged ? $event->companyId : $event->analysis->company_id);
        if (! $company) {
            return;
        }
        try {
            $this->scores->recalculate($company);
        } catch (Throwable $e) {
            Log::warning('scoring.lead_failed', ['company' => $company->uuid, 'error' => $e->getMessage()]);
        }
    }
}
