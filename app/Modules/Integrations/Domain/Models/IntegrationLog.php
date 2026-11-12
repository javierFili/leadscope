<?php

namespace App\Modules\Integrations\Domain\Models;

use Illuminate\Database\Eloquent\Model;

class IntegrationLog extends Model
{
    public const UPDATED_AT = null;

    protected $guarded = ['id'];

    protected $casts = ['success' => 'boolean', 'created_at' => 'datetime'];
}
