<?php

namespace App\Modules\AIAnalysis\Domain\Models;

use App\Modules\AIAnalysis\Domain\Enums\AiAnalysisStatus;
use App\Modules\AIAnalysis\Domain\Enums\AiAnalysisType;
use App\Modules\Core\Domain\Models\Concerns\HasUuid;
use App\Modules\Leads\Domain\Models\Company;
use App\Modules\WebsiteAnalysis\Domain\Models\WebsiteAnalysis;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOne;

class AiAnalysis extends Model
{
    use HasUuid;

    protected $guarded = ['id', 'uuid'];

    protected $casts = [
        'type' => AiAnalysisType::class,
        'status' => AiAnalysisStatus::class,
        'input_reference' => 'array',
        'context' => 'array',
        'served_by_fallback' => 'boolean',
        'started_at' => 'datetime',
        'finished_at' => 'datetime',
    ];

    public function company(): BelongsTo
    {
        return $this->belongsTo(Company::class)->withTrashed();
    }

    public function websiteAnalysis(): BelongsTo
    {
        return $this->belongsTo(WebsiteAnalysis::class);
    }

    public function promptVersion(): BelongsTo
    {
        return $this->belongsTo(AiPromptVersion::class);
    }

    public function result(): HasOne
    {
        return $this->hasOne(AiAnalysisResult::class);
    }
}
