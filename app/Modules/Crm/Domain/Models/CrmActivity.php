<?php

namespace App\Modules\Crm\Domain\Models;

use App\Modules\Core\Domain\Models\Concerns\HasUuid;
use App\Modules\Crm\Domain\Enums\ActivityType;
use App\Modules\Users\Domain\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class CrmActivity extends Model
{
    use HasUuid;

    protected $guarded = ['id', 'uuid'];

    protected $casts = ['type' => ActivityType::class, 'due_at' => 'datetime', 'done_at' => 'datetime', 'automatic' => 'boolean'];

    public function deal(): BelongsTo
    {
        return $this->belongsTo(Deal::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
