<?php

namespace App\Modules\Outreach\Domain\Models;

use App\Modules\Reports\Domain\Models\ReportVersion;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class EmailAttachment extends Model
{
    public const UPDATED_AT = null;

    protected $table = 'email_attachments';

    protected $guarded = ['id'];

    protected $casts = ['cc' => 'array', 'bcc' => 'array', 'details' => 'array', 'created_at' => 'datetime'];

    public function reportVersion(): BelongsTo
    {
        return $this->belongsTo(ReportVersion::class);
    }
}
