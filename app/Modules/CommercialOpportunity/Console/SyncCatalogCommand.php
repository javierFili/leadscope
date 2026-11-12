<?php

namespace App\Modules\CommercialOpportunity\Console;

use App\Modules\CommercialOpportunity\Application\CatalogSynchronizer;
use Illuminate\Console\Command;

class SyncCatalogCommand extends Command
{
    protected $signature = 'opportunities:sync-catalog';

    protected $description = 'Insert the default services and opportunity signals that are missing (existing records are never modified)';

    public function handle(CatalogSynchronizer $sync): int
    {
        $r = $sync->sync();
        $this->info("Services created: {$r['services']} · Signals created: {$r['signals']}");

        return self::SUCCESS;
    }
}
