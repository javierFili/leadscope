<?php

namespace App\Modules\Crm\Domain\Models;

use App\Modules\Crm\Domain\Enums\DealStage;
use App\Modules\Users\Domain\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class DealStageHistory extends Model
{
    public const UPDATED_AT = null;

    protected $table = 'deal_stage_history';

    protected $guarded = ['id'];

    protected $casts = ['from_stage' => DealStage::class, 'to_stage' => DealStage::class, 'automatic' => 'boolean'];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
