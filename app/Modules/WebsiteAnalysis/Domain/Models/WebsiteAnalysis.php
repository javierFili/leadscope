<?php

namespace App\Modules\WebsiteAnalysis\Domain\Models;

use App\Modules\Core\Domain\Models\Concerns\HasUuid;
use App\Modules\Leads\Domain\Models\Company;
use App\Modules\Users\Domain\Models\User;
use App\Modules\WebsiteAnalysis\Domain\Enums\AnalysisStatus;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class WebsiteAnalysis extends Model
{
    use HasFactory, HasUuid;

    public const VERSION = '1.0';

    protected $guarded = ['id', 'uuid'];

    protected $casts = [
        'status' => AnalysisStatus::class,
        'strategies' => 'array',
        'homepage_signals' => 'array',
        'started_at' => 'datetime',
        'finished_at' => 'datetime',
    ];

    public function company(): BelongsTo
    {
        return $this->belongsTo(Company::class)->withTrashed();
    }

    public function runs(): HasMany
    {
        return $this->hasMany(WebsiteAnalysisRun::class);
    }

    public function findings(): HasMany
    {
        return $this->hasMany(WebsiteFinding::class);
    }

    public function requester(): BelongsTo
    {
        return $this->belongsTo(User::class, 'requested_by');
    }

    public function run(string $strategy): ?WebsiteAnalysisRun
    {
        return $this->runs->firstWhere('strategy', $strategy);
    }
}
