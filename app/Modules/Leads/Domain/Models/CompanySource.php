<?php

namespace App\Modules\Leads\Domain\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class CompanySource extends Model
{
    protected $guarded = ['id'];

    protected $casts = [
        'fields_provided' => 'array',
        'payload' => 'array',
        'fetched_at' => 'datetime',
        'expires_at' => 'datetime',
        'purged_at' => 'datetime',
    ];

    public function company(): BelongsTo
    {
        return $this->belongsTo(Company::class);
    }
}
