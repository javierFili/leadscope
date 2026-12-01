<?php

namespace App\Modules\Leads\Console;

use App\Modules\Leads\Domain\Models\Company;
use Illuminate\Console\Command;

/** tax_id = vat_number (Italian Partita IVA) where no fiscal id is recorded yet. Dry run by default; idempotent. */
class BackfillTaxIdsCommand extends Command
{
    protected $signature = 'leads:backfill-tax-ids {--apply : Write the values}';

    protected $description = 'Copy existing VAT numbers to the fiscal id columns';

    public function handle(): int
    {
        $query = Company::withTrashed()->whereNull('tax_id')->whereNotNull('vat_number')->where('vat_number', '!=', '');
        $total = (clone $query)->count();
        if (! $this->option('apply')) {
            $this->warn("Dry run: {$total} compan(y/ies) would get a fiscal id. Re-run with --apply.");

            return self::SUCCESS;
        }
        $query->chunkById(500, fn ($companies) => $companies->each(fn (Company $c) => $c->forceFill([
            'tax_id' => $c->vat_number, 'tax_id_type' => 'PIVA', 'tax_id_source' => $c->vat_source, 'tax_id_source_reference' => $c->vat_source_reference,
        ])->save()));
        $this->info("{$total} fiscal id(s) copied.");

        return self::SUCCESS;
    }
}
