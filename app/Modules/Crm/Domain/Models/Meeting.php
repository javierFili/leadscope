<?php

namespace App\Modules\Crm\Domain\Models;

use App\Modules\Core\Domain\Models\Concerns\HasUuid;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Meeting extends Model
{
    use HasUuid;

    protected $guarded = ['id', 'uuid'];

    protected $casts = ['scheduled_at' => 'datetime', 'attendees' => 'array', 'duration_min' => 'integer'];

    public function deal(): BelongsTo
    {
        return $this->belongsTo(Deal::class);
    }
}
