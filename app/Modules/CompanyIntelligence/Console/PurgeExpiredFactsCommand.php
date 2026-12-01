<?php

namespace App\Modules\CompanyIntelligence\Console;

use App\Modules\CompanyIntelligence\Application\FactRecorder;
use App\Modules\CompanyIntelligence\Domain\Models\CompanyFact;
use Illuminate\Console\Command;

/** Expired facts stop being current (kept as history) and the companies are re-denormalized. */
class PurgeExpiredFactsCommand extends Command
{
    protected $signature = 'intelligence:expire-facts {--dry-run : Only count}';

    protected $description = 'Mark expired company facts as no longer current';

    public function handle(FactRecorder $recorder): int
    {
        $expired = CompanyFact::query()->where('is_current', true)->whereNotNull('expires_at')->where('expires_at', '<=', now());
        $companies = (clone $expired)->distinct()->pluck('company_id');
        $total = (clone $expired)->count();
        if ($this->option('dry-run')) {
            $this->warn("Dry run: {$total} fact(s) of {$companies->count()} company(ies) would expire.");

            return self::SUCCESS;
        }
        $expired->update(['is_current' => false]);
        $companies->each(fn ($id) => $recorder->changed((int) $id));
        $this->info("{$total} fact(s) expired.");

        return self::SUCCESS;
    }
}
