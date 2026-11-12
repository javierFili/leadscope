<?php

namespace App\Modules\Leads\Presentation\Http\Resources;

use Illuminate\Http\Request;

class CompanyDetailResource extends CompanyResource
{
    public function toArray(Request $request): array
    {
        return parent::toArray($request) + [
            'contacts' => $this->contacts->map(fn ($c) => [
                'id' => $c->id,
                'type' => $c->type->value,
                'value' => $c->value,
                'label' => $c->label,
                'source' => $c->source,
                'source_reference' => $c->source_reference,
                'is_primary' => $c->is_primary,
                'verified_at' => $c->verified_at?->toIso8601String(),
                'created_at' => $c->created_at?->toIso8601String(),
            ]),
            'source_records' => $this->sources->sortByDesc('fetched_at')->values()->map(fn ($s) => [
                'id' => $s->id,
                'provider' => $s->provider,
                'source_type' => $s->source_type,
                'external_id' => $s->external_id,
                'fields_provided' => $s->fields_provided ?? [],
                'attribution' => $s->attribution,
                'fetched_at' => $s->fetched_at?->toIso8601String(),
                'expires_at' => $s->expires_at?->toIso8601String(),
                'purged_at' => $s->purged_at?->toIso8601String(),
            ]),
            'assignee' => $this->assignee?->only(['id', 'name']),
        ];
    }
}
