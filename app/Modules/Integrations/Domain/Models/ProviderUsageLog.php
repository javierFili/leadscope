<?php

namespace App\Modules\Integrations\Domain\Models;

use Illuminate\Database\Eloquent\Model;

class ProviderUsageLog extends Model
{
    public const UPDATED_AT = null;

    protected $guarded = ['id'];

    protected $casts = ['estimated_cost_usd' => 'float', 'created_at' => 'datetime'];
}
