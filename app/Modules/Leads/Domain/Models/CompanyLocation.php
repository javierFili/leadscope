<?php

namespace App\Modules\Leads\Domain\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** A branch/site of a company (e.g. several Google places sharing the corporate domain). */
class CompanyLocation extends Model
{
    protected $guarded = ['id'];

    protected $casts = ['latitude' => 'float', 'longitude' => 'float', 'fetched_at' => 'datetime', 'expires_at' => 'datetime', 'is_headquarters' => 'boolean'];

    public function company(): BelongsTo
    {
        return $this->belongsTo(Company::class);
    }
}
