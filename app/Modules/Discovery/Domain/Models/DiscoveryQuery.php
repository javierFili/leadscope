<?php

namespace App\Modules\Discovery\Domain\Models;

use Illuminate\Database\Eloquent\Model;

class DiscoveryQuery extends Model
{
    public const UPDATED_AT = null;

    protected $guarded = ['id'];

    protected $casts = ['request' => 'array', 'success' => 'boolean', 'created_at' => 'datetime'];
}
