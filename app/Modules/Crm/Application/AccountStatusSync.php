<?php

namespace App\Modules\Crm\Application;

use App\Modules\Crm\Domain\Enums\DealStage;
use App\Modules\Crm\Domain\Models\Deal;
use App\Modules\Leads\Application\Services\CompanyService;

/**
 * One-way sync deal stage → companies.commercial_status (docs/LEADSCOPE_2_MIGRATION_PLAN.md §3).
 * A lost deal only discards the account when no other deal of the company is still open.
 */
class AccountStatusSync
{
    public function __construct(private readonly CompanyService $companies) {}

    public function sync(Deal $deal): void
    {
        $company = $deal->company;
        if (! $company || $company->trashed()) {
            return;
        }
        if ($deal->stage === DealStage::Lost && Deal::query()->open()->where('company_id', $company->id)->whereKeyNot($deal->id)->exists()) {
            return;
        }
        $this->companies->changeStatus($company, $deal->stage->commercialStatus(), 'CRM: '.$deal->stage->label());
    }
}
