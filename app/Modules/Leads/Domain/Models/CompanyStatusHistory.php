<?php

namespace App\Modules\Leads\Domain\Models;

use App\Modules\Users\Domain\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class CompanyStatusHistory extends Model
{
    public const UPDATED_AT = null;

    protected $table = 'company_status_history';

    protected $guarded = ['id'];

    protected $casts = ['created_at' => 'datetime'];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
