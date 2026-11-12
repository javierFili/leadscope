<?php

namespace App\Modules\Assessments\Domain\Models;

use App\Modules\Assessments\Domain\Enums\AnalyzerRunStatus;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class AssessmentAnalyzerRun extends Model
{
    protected $guarded = ['id'];

    protected $casts = [
        'status' => AnalyzerRunStatus::class,
        'data' => 'array',
        'started_at' => 'datetime',
        'finished_at' => 'datetime',
    ];

    public function assessment(): BelongsTo
    {
        return $this->belongsTo(Assessment::class);
    }
}
