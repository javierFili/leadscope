<?php

namespace App\Modules\Discovery\Console;

use App\Modules\Discovery\Domain\Models\DiscoveryResultItem;
use Illuminate\Console\Command;

class PurgeExpiredCandidatesCommand extends Command
{
    protected $signature = 'discovery:purge-expired-candidates';

    protected $description = 'Remove cached provider candidates of unresolved discovery results after the provider retention period';

    public function handle(): int
    {
        $count = DiscoveryResultItem::query()->whereNotNull('candidate')->where('candidate_expires_at', '<=', now())
            ->update(['candidate' => null]);
        $this->info("Purged {$count} expired candidate snapshot(s).");

        return self::SUCCESS;
    }
}
