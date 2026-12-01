<?php

namespace App\Modules\Discovery\Console;

use App\Modules\Discovery\Domain\Models\DiscoveryResultItem;
use Illuminate\Console\Command;

/**
 * Google Places retention (config google_places.retention_days, decision D4 option b):
 *  - cached candidates of unresolved results are removed when they expire;
 *  - the name and address copied from Places into discovery results are removed after the
 *    retention period (the place_id and the link to the company are kept).
 */
class PurgeExpiredCandidatesCommand extends Command
{
    protected $signature = 'discovery:purge-expired-candidates {--dry-run : Only count what would be purged}';

    protected $description = 'Remove provider data of discovery results after the provider retention period';

    public function handle(): int
    {
        $candidates = DiscoveryResultItem::query()->whereNotNull('candidate')->where('candidate_expires_at', '<=', now());
        $details = DiscoveryResultItem::query()->whereNull('data_purged_at')
            ->where('created_at', '<=', now()->subDays((int) config('google_places.retention_days', 30)))
            ->whereHas('run', fn ($q) => $q->where('provider', 'google_places'));

        if ($this->option('dry-run')) {
            $this->info("Would purge {$candidates->count()} expired candidate snapshot(s) and the name/address of {$details->count()} discovery result(s).");

            return self::SUCCESS;
        }

        $count = $candidates->update(['candidate' => null]);
        $purged = $details->update(['name' => '', 'address' => null, 'data_purged_at' => now()]);
        $this->info("Purged {$count} expired candidate snapshot(s) and the name/address of {$purged} discovery result(s).");

        return self::SUCCESS;
    }
}
