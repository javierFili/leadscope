<?php

namespace App\Modules\Crm\Console;

use App\Modules\Crm\Application\DealService;
use App\Modules\Crm\Domain\Enums\DealStage;
use App\Modules\Leads\Domain\Models\Company;
use Illuminate\Console\Command;

/**
 * Creates a deal for companies already worked commercially (contacted / follow_up / converted) that have none.
 * Dry run by default; idempotent (a company with any deal is skipped). Converted → Won with amount unknown (null).
 */
class BackfillDealsCommand extends Command
{
    protected $signature = 'crm:backfill-deals {--apply : Create the deals (without it, only shows what would be created)}';

    protected $description = 'Create CRM deals for companies already contacted, in follow-up or converted';

    private const MAP = ['contacted' => DealStage::Contacted, 'follow_up' => DealStage::Replied, 'converted' => DealStage::Won];

    public function handle(DealService $deals): int
    {
        $companies = Company::query()->whereIn('commercial_status', array_keys(self::MAP))
            ->whereNotExists(fn ($q) => $q->selectRaw('1')->from('deals')->whereColumn('deals.company_id', 'companies.id'))
            ->orderBy('id')->get();

        $this->table(['Company', 'Status', 'Deal stage'], $companies->map(fn (Company $c) => [$c->name, $c->commercial_status->value, self::MAP[$c->commercial_status->value]->value])->all());
        if (! $this->option('apply')) {
            $this->warn("Dry run: {$companies->count()} deal(s) would be created. Re-run with --apply.");

            return self::SUCCESS;
        }

        foreach ($companies as $company) {
            // Converted → Won with the real amount unknown (null).
            $deals->create($company, ['stage' => self::MAP[$company->commercial_status->value]->value, 'source' => 'backfill', 'created_by_backfill' => true, 'reason' => 'Migrated from the account status'], true, 'crm:backfill-deals');
        }
        $this->info("{$companies->count()} deal(s) created.");

        return self::SUCCESS;
    }
}
