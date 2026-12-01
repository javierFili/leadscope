<?php

namespace App\Modules\Integrations\Domain\Models;

use Illuminate\Database\Eloquent\Model;

class ProviderPrice extends Model
{
    protected $guarded = ['id'];

    protected $casts = [
        'unit_cost_usd' => 'float',
        'free_units_per_month' => 'integer',
        'effective_from' => 'date',
        'verified_at' => 'date',
    ];
}
