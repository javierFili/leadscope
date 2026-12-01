<?php

namespace App\Modules\CompanyIntelligence\Events;

use Illuminate\Foundation\Events\Dispatchable;

/** Current facts of a company changed (the Lead Score listens to recalculate). */
class CompanyFactsChanged
{
    use Dispatchable;

    public function __construct(public readonly int $companyId) {}
}
