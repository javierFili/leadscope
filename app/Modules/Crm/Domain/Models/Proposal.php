<?php

namespace App\Modules\Crm\Domain\Models;

use App\Modules\Core\Domain\Models\Concerns\HasUuid;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Proposal extends Model
{
    use HasUuid;

    protected $guarded = ['id', 'uuid'];

    protected $casts = ['amount' => 'decimal:2', 'sent_at' => 'datetime', 'decided_at' => 'datetime', 'version' => 'integer'];

    public function deal(): BelongsTo
    {
        return $this->belongsTo(Deal::class);
    }
}
