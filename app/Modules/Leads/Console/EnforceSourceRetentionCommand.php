<?php

namespace App\Modules\Leads\Console;

use App\Modules\Leads\Application\Services\SourceRetentionService;
use Illuminate\Console\Command;

class EnforceSourceRetentionCommand extends Command
{
    protected $signature = 'leads:enforce-source-retention';

    protected $description = 'Purge provider data whose retention period (set by each provider policy) has expired';

    public function handle(SourceRetentionService $service): int
    {
        $count = $service->purgeExpired();
        $this->info("Purged {$count} expired provider source record(s).");

        return self::SUCCESS;
    }
}
