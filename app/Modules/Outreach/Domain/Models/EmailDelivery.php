<?php

namespace App\Modules\Outreach\Domain\Models;

use App\Modules\Core\Domain\Models\Concerns\HasUuid;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class EmailDelivery extends Model
{
    use HasUuid;

    protected $guarded = ['id', 'uuid'];

    protected $casts = ['cc' => 'array', 'bcc' => 'array', 'queued_at' => 'datetime', 'sent_at' => 'datetime', 'failed_at' => 'datetime'];

    public function draft(): BelongsTo
    {
        return $this->belongsTo(EmailDraft::class, 'email_draft_id');
    }

    public function events(): HasMany
    {
        return $this->hasMany(EmailDeliveryEventRecord::class)->orderBy('id');
    }
}
