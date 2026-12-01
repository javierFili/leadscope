<?php

namespace App\Modules\Crm\Application;

use App\Modules\Crm\Domain\Models\Communication;
use App\Modules\Crm\Domain\Models\Deal;
use Illuminate\Support\Facades\Auth;

/** Contacts that really happened. Email deliveries are recorded once (unique email_delivery_id). */
class CommunicationRecorder
{
    /** @param array<string, mixed> $data */
    public function record(int $companyId, ?Deal $deal, array $data): Communication
    {
        $attributes = $data + ['company_id' => $companyId, 'deal_id' => $deal?->id, 'direction' => 'outbound', 'occurred_at' => now(), 'recorded_by' => Auth::id(), 'created_at' => now()];
        if (! empty($data['email_delivery_id'])) {
            return Communication::firstOrCreate(['email_delivery_id' => $data['email_delivery_id']], $attributes);
        }

        return Communication::create($attributes);
    }
}
