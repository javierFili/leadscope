<?php

namespace App\Modules\Outreach\Domain\Models;

use App\Modules\Users\Domain\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class EmailDraftVersion extends Model
{
    public const UPDATED_AT = null;

    protected $table = 'email_draft_versions';

    protected $guarded = ['id'];

    protected $casts = ['cc' => 'array', 'bcc' => 'array', 'details' => 'array', 'created_at' => 'datetime'];

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }
}
