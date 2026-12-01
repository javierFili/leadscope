<?php

namespace App\Modules\CompanyIntelligence\Console;

use App\Modules\CompanyIntelligence\Application\Contributors\AssessmentContributor;
use App\Modules\CompanyIntelligence\Application\Contributors\PlacesContributor;
use App\Modules\Leads\Domain\Models\Company;
use Illuminate\Console\Command;

/** Rebuilds facts from data already stored (listing, branches, technical assessments). Idempotent: same values only refresh. */
class RebuildFactsCommand extends Command
{
    protected $signature = 'intelligence:rebuild-facts {--company= : Only this company (uuid)}';

    protected $description = 'Derive company facts from existing listings and technical assessments';

    public function handle(PlacesContributor $places, AssessmentContributor $assessments): int
    {
        $query = Company::query()->when($this->option('company'), fn ($q, $uuid) => $q->where('uuid', $uuid))->orderBy('id');
        $count = 0;
        $query->chunkById(200, function ($companies) use ($places, $assessments, &$count) {
            foreach ($companies as $company) {
                $places->contribute($company);
                $assessments->contribute($company->id);
                $count++;
            }
        });
        $this->info("Facts rebuilt for {$count} companies.");

        return self::SUCCESS;
    }
}
