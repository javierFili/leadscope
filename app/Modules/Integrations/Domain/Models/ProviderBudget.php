<?php

namespace App\Modules\Integrations\Domain\Models;

use Illuminate\Database\Eloquent\Model;

class ProviderBudget extends Model
{
    public const GLOBAL = 'global';

    protected $guarded = ['id'];

    protected $casts = [
        'monthly_limit_usd' => 'float',
        'alert_threshold_pct' => 'integer',
        'active' => 'boolean',
    ];
}
