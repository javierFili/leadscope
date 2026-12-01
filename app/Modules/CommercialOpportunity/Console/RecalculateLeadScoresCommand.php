<?php

namespace App\Modules\CommercialOpportunity\Console;

use App\Modules\CommercialOpportunity\Application\LeadScoreService;
use App\Modules\Leads\Domain\Models\Company;
use Illuminate\Console\Command;

class RecalculateLeadScoresCommand extends Command
{
    protected $signature = 'scoring:lead {--company= : Only this company (uuid)} {--force : Store a new result even if the input did not change}';

    protected $description = 'Calculate the Lead Score of every company (unchanged inputs are skipped)';

    public function handle(LeadScoreService $scores): int
    {
        $count = 0;
        Company::query()->when($this->option('company'), fn ($q, $u) => $q->where('uuid', $u))->orderBy('id')
            ->chunkById(200, function ($companies) use ($scores, &$count) {
                foreach ($companies as $company) {
                    $scores->recalculate($company, (bool) $this->option('force'));
                    $count++;
                }
            });
        $this->info("Lead Score checked for {$count} companies.");

        return self::SUCCESS;
    }
}
