<?php

namespace App\Modules\Reports\Domain\Models;

use App\Modules\Core\Domain\Models\Concerns\HasUuid;
use App\Modules\Leads\Domain\Models\Company;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

class Report extends Model
{
    use HasUuid;

    public const TYPES = [
        'website_analysis' => 'Website Analysis Report',
        'business_opportunity' => 'Business Opportunity Report',
        'executive_summary' => 'Executive Summary',
        'consolidated' => 'Consolidated Assessment Report',
    ];

    protected $guarded = ['id', 'uuid'];

    public function company(): BelongsTo
    {
        return $this->belongsTo(Company::class)->withTrashed();
    }

    public function versions(): HasMany
    {
        return $this->hasMany(ReportVersion::class)->orderByDesc('version');
    }

    public function latestVersion(): HasOne
    {
        return $this->hasOne(ReportVersion::class)->latestOfMany('version');
    }
}
