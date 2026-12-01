<?php

namespace App\Modules\CompanyIntelligence\Domain\Contracts;

use App\Modules\CompanyIntelligence\Domain\DTOs\FactView;

/** Read-side contract for other modules (no direct access to company_facts). */
interface CompanyFactReader
{
    /** @return list<FactView> current, non-expired facts; optionally only some keys */
    public function current(int $companyId, ?array $keys = null): array;
}
