<?php

namespace App\Modules\Leads\Application\Services;

use App\Modules\Core\Application\Services\ActivityLogger;
use App\Modules\Leads\Domain\Models\CompanySource;
use Illuminate\Support\Facades\DB;

/**
 * Enforces provider retention (expires_at is set by each provider policy, e.g.
 * Google Places content ≤ 30 days). On expiry the raw snapshot is removed and
 * provider-only cached fields (rating, ratings_count and, per decision D4 option b of
 * 2026-12-01, the coordinates) are cleared unless a
 * still-valid source of the same provider exists. Identifiers allowed to be
 * kept indefinitely (e.g. Google place_id) are preserved.
 */
class SourceRetentionService
{
    private const PROVIDER_CACHED_FIELDS = ['rating', 'ratings_count', 'latitude', 'longitude'];

    public function __construct(private readonly ActivityLogger $activity) {}

    public function purgeExpired(): int
    {
        $count = 0;
        CompanySource::query()
            ->whereNotNull('expires_at')->where('expires_at', '<=', now())->whereNull('purged_at')
            ->with('company')
            ->chunkById(200, function ($sources) use (&$count) {
                foreach ($sources as $source) {
                    DB::transaction(function () use ($source) {
                        $source->update(['payload' => null, 'purged_at' => now()]);
                        $company = $source->company;
                        if (! $company) {
                            return;
                        }
                        $stillValid = $company->sources()->where('provider', $source->provider)->whereNull('purged_at')
                            ->where(fn ($q) => $q->whereNull('expires_at')->orWhere('expires_at', '>', now()))->exists();
                        $provided = $source->fields_provided ?? [];
                        if (! $stillValid) {
                            $clear = array_fill_keys(array_intersect(self::PROVIDER_CACHED_FIELDS, $provided), null);
                            if ($clear) {
                                $company->forceFill($clear)->save();
                            }
                        }
                        $this->activity->log('Leads', 'source.purged', 'Expired :provider data purged (retention policy)', 'company', $company->id, $company->id, userId: null, replace: ['provider' => $source->provider]);
                    });
                    $count++;
                }
            });

        return $count;
    }
}
