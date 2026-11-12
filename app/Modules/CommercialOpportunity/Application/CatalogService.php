<?php

namespace App\Modules\CommercialOpportunity\Application;

use App\Modules\CommercialOpportunity\Domain\Models\CommercialService;
use App\Modules\CommercialOpportunity\Domain\Models\SignalDefinition;
use App\Modules\Core\Application\Services\AuditLogger;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

/** Edits of the service catalog and signal definitions (audited; affect future analyses only). */
class CatalogService
{
    public function __construct(private readonly AuditLogger $audit, private readonly SignalRuleEvaluator $rules) {}

    public function saveService(array $data, ?CommercialService $service = null): CommercialService
    {
        $old = $service?->toArray();
        $service ??= new CommercialService(['code' => $data['code']]);
        $service->fill(collect($data)->only(['name', 'description', 'category', 'commercial_value', 'relevant_categories', 'is_active', 'sort_order'])->all() + ['updated_by' => Auth::id()])->save();
        $this->audit->record($old ? 'opportunity.service_updated' : 'opportunity.service_created', 'commercial_service', $service->id, $old ?? [], $service->toArray());

        return $service;
    }

    public function saveSignal(SignalDefinition $signal, array $data): SignalDefinition
    {
        $old = $signal->load('services')->toArray();
        DB::transaction(function () use ($signal, $data) {
            $attrs = collect($data)->only(['name', 'description', 'need', 'priority', 'base_confidence', 'relevant_categories', 'is_active'])->all();
            if (array_key_exists('rule', $data)) {
                $attrs['rule'] = $this->rules->validate($data['rule']);
            }
            $signal->fill($attrs + ['updated_by' => Auth::id()])->save();
            if (array_key_exists('services', $data)) {
                $signal->services()->sync(CommercialService::whereIn('code', (array) $data['services'])->pluck('id'));
                $signal->touch();
            }
        });
        $this->audit->record('opportunity.signal_updated', 'opportunity_signal_definition', $signal->id, $old, $signal->fresh('services')->toArray());

        return $signal->fresh('services');
    }

    public function createSignal(array $data): SignalDefinition
    {
        $signal = new SignalDefinition(['code' => $data['code'], 'category' => $data['category'] ?? 'custom', 'rule' => $this->rules->validate($data['rule'] ?? null), 'name' => $data['name'], 'need' => $data['need'], 'priority' => $data['priority']]);
        $signal->save();

        return $this->saveSignal($signal, $data);
    }
}
