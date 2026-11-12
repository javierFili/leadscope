<?php

namespace App\Modules\Core\Domain\Models;

use App\Modules\Core\Domain\Enums\ProcessStatus;
use App\Modules\Core\Domain\Models\Concerns\HasUuid;
use App\Modules\Core\Support\Translatable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A background process visible in the dashboard ("Procesos en ejecución").
 * progress_total is null when the work cannot be measured: the UI then shows
 * an indeterminate state instead of an invented percentage.
 */
class TrackedProcess extends Model
{
    use HasUuid;

    protected $guarded = ['id'];

    protected $casts = [
        'status' => ProcessStatus::class,
        'started_at' => 'datetime',
        'finished_at' => 'datetime',
        'progress_current' => 'integer',
        'progress_total' => 'integer',
        'label_params' => 'array',
        'result_params' => 'array',
    ];

    /** Label translated into the current locale. */
    public function displayLabel(?string $locale = null): string
    {
        return (string) Translatable::render($this->label, $locale, $this->label_params ?? []);
    }

    public function displayResult(?string $locale = null): ?string
    {
        return $this->result_message === null ? null : (string) Translatable::render($this->result_message, $locale, $this->result_params ?? []);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(config('auth.providers.users.model'));
    }

    public function progressPercent(): ?int
    {
        if (! $this->progress_total) {
            return $this->status === ProcessStatus::Completed ? 100 : null;
        }

        return (int) min(100, round($this->progress_current / $this->progress_total * 100));
    }

    public function scopeActive(Builder $query): Builder
    {
        return $query->whereIn('status', [ProcessStatus::Queued, ProcessStatus::Running]);
    }
}
