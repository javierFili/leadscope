<?php

namespace App\Modules\CommercialOpportunity\Application;

use App\Modules\CommercialOpportunity\Domain\Models\CommercialService;
use App\Modules\CommercialOpportunity\Domain\Models\SignalDefinition;
use Illuminate\Support\Facades\DB;

/**
 * Seeds the default catalog from config/commercial_opportunity.php. Only
 * MISSING codes are inserted: edits made in the application are never overwritten.
 */
class CatalogSynchronizer
{
    /** @return array{services: int, signals: int} records created */
    public function sync(): array
    {
        return DB::transaction(function () {
            $created = ['services' => 0, 'signals' => 0];
            $order = 0;
            foreach ((array) config('commercial_opportunity.services') as $code => $s) {
                $service = CommercialService::firstOrCreate(['code' => $code], [
                    'name' => $s['name'], 'description' => $s['description'] ?? null, 'category' => $s['category'],
                    'commercial_value' => $s['value'] ?? 30, 'relevant_categories' => $s['categories'] ?? null, 'sort_order' => ++$order,
                ]);
                $created['services'] += $service->wasRecentlyCreated ? 1 : 0;
            }
            foreach ((array) config('commercial_opportunity.signals') as $code => $s) {
                $signal = SignalDefinition::firstOrCreate(['code' => $code], [
                    'name' => $s['name'], 'description' => $s['description'] ?? null, 'category' => $s['category'], 'need' => $s['need'],
                    'rule' => $s['rule'], 'priority' => $s['priority'], 'base_confidence' => $s['confidence'] ?? 0.8,
                    'relevant_categories' => $s['categories'] ?? null,
                ]);
                if ($signal->wasRecentlyCreated) {
                    $created['signals']++;
                    $signal->services()->sync(CommercialService::whereIn('code', $s['services'] ?? [])->pluck('id'));
                }
            }

            return $created;
        });
    }

    public function ensure(): void
    {
        if (! SignalDefinition::query()->exists()) {
            $this->sync();
        }
    }

    /** Fingerprint of the catalog content (part of the analysis input hash): any edit produces a new analysis. */
    public function version(): string
    {
        return md5(json_encode([
            CommercialService::query()->orderBy('code')->get(['code', 'commercial_value', 'relevant_categories', 'is_active'])->toArray(),
            SignalDefinition::query()->orderBy('code')->get(['code', 'rule', 'priority', 'base_confidence', 'relevant_categories', 'is_active'])->toArray(),
            DB::table('opportunity_signal_service')->orderBy('opportunity_signal_definition_id')->orderBy('commercial_service_id')->get()->toArray(),
        ]));
    }
}
