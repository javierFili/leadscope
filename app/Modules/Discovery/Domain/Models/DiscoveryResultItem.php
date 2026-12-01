<?php

namespace App\Modules\Discovery\Domain\Models;

use App\Modules\Leads\Domain\Models\Company;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class DiscoveryResultItem extends Model
{
    public const ACTION_CREATED = 'created';

    public const ACTION_UPDATED = 'updated';

    public const ACTION_PENDING = 'pending_review';

    public const ACTION_SKIPPED = 'skipped';

    public const ACTION_LINKED = 'linked';

    public const ACTION_IGNORED = 'ignored';

    protected $table = 'discovery_results';

    protected $guarded = ['id'];

    protected $casts = [
        'candidate' => 'array',
        'match_reasons' => 'array',
        'candidate_expires_at' => 'datetime',
        'data_purged_at' => 'datetime',
        'resolved_at' => 'datetime',
    ];

    public function run(): BelongsTo
    {
        return $this->belongsTo(DiscoveryRun::class, 'discovery_run_id');
    }

    public function company(): BelongsTo
    {
        return $this->belongsTo(Company::class)->withTrashed();
    }

    public function matchedCompany(): BelongsTo
    {
        return $this->belongsTo(Company::class, 'matched_company_id')->withTrashed();
    }
}
