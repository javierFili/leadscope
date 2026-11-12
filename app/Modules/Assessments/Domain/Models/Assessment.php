<?php

namespace App\Modules\Assessments\Domain\Models;

use App\Modules\Assessments\Domain\Enums\AssessmentStatus;
use App\Modules\Core\Domain\Models\Concerns\HasUuid;
use App\Modules\Leads\Domain\Models\Company;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Assessment extends Model
{
    use HasFactory, HasUuid;

    /** Engine version: bump when the persistence/scoring semantics change. */
    public const ENGINE_VERSION = '1.0';

    protected $guarded = ['id', 'uuid'];

    protected $casts = [
        'status' => AssessmentStatus::class,
        'coverage' => 'float',
        'confidence' => 'float',
        'score' => 'integer',
        'score_breakdown' => 'array',
        'summary' => 'array',
        'started_at' => 'datetime',
        'finished_at' => 'datetime',
        'expires_at' => 'datetime',
    ];

    public function company(): BelongsTo
    {
        return $this->belongsTo(Company::class)->withTrashed();
    }

    public function runs(): HasMany
    {
        return $this->hasMany(AssessmentAnalyzerRun::class)->orderBy('id');
    }

    public function findings(): HasMany
    {
        return $this->hasMany(AssessmentFinding::class);
    }

    public function scopeUsable(Builder $q): Builder
    {
        return $q->whereIn('status', AssessmentStatus::usable());
    }

    public function isStale(): bool
    {
        return $this->expires_at !== null && $this->expires_at->isPast();
    }
}
