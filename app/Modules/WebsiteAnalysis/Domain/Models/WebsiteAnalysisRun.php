<?php

namespace App\Modules\WebsiteAnalysis\Domain\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class WebsiteAnalysisRun extends Model
{
    protected $guarded = ['id'];

    protected $casts = ['fetched_at' => 'datetime', 'has_field_data' => 'boolean'];

    public function analysis(): BelongsTo
    {
        return $this->belongsTo(WebsiteAnalysis::class, 'website_analysis_id');
    }

    public function metrics(): HasMany
    {
        return $this->hasMany(WebsiteMetric::class);
    }

    public function audits(): HasMany
    {
        return $this->hasMany(WebsiteAudit::class);
    }
}
