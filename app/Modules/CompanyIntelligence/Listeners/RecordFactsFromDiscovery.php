<?php

namespace App\Modules\CompanyIntelligence\Listeners;

use App\Modules\CompanyIntelligence\Application\Contributors\PlacesContributor;
use App\Modules\CompanyIntelligence\Application\FactRecorder;
use App\Modules\CompanyIntelligence\Domain\Enums\FactType;
use App\Modules\Discovery\Application\Services\SectorDirectory;
use App\Modules\Discovery\Events\DiscoveryCompleted;
use App\Modules\Leads\Domain\Models\Company;
use Illuminate\Support\Facades\Log;
use Throwable;

/** New companies of a discovery run: listing facts, plus the sector searched (an inference) when the search used one. */
class RecordFactsFromDiscovery
{
    public function __construct(private readonly PlacesContributor $places, private readonly FactRecorder $facts, private readonly SectorDirectory $sectors) {}

    public function handle(DiscoveryCompleted $event): void
    {
        $sector = $this->sectors->find($event->run->criteria['sector'] ?? null);
        foreach (Company::query()->whereIn('id', $event->createdCompanyIds)->get() as $company) {
            try {
                if ($sector) {
                    $this->facts->record($company->id, 'sector', ['code' => $sector->parent?->code ?? $sector->code, 'subsector' => $sector->parent ? $sector->code : null, 'name' => $sector->name_es],
                        FactType::Inference, 0.6, 'discovery', 'discovery_search@1', 'discovery_run:'.$event->run->uuid, ['search' => $event->run->label], notify: false);
                }
                $this->places->contribute($company);
            } catch (Throwable $e) {
                Log::warning('intelligence.discovery_facts_failed', ['company' => $company->uuid, 'error' => $e->getMessage()]);
            }
        }
    }
}
