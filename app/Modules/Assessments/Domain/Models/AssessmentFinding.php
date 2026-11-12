<?php

namespace App\Modules\Assessments\Domain\Models;

use App\Modules\Assessments\Domain\Enums\CheckStatus;
use App\Modules\Assessments\Domain\Enums\Severity;
use App\Modules\Core\Support\Translatable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class AssessmentFinding extends Model
{
    protected $guarded = ['id'];

    protected $casts = [
        'status' => CheckStatus::class,
        'severity' => Severity::class,
        'confidence' => 'float',
        'params' => 'array',
        'evidence' => 'array',
        'detected_at' => 'datetime',
    ];

    public function assessment(): BelongsTo
    {
        return $this->belongsTo(Assessment::class);
    }

    /** Texts rendered in the requested locale (stored as English templates + params). */
    public function translated(?string $locale = null): array
    {
        $render = fn (?string $text) => $text === null || $text === '' ? $text : (string) Translatable::render($text, $locale, $this->params ?? []);

        return [
            'title' => $render($this->title),
            'description' => $render($this->description),
            'recommendation' => $render($this->recommendation),
        ];
    }

    public function toPayload(?string $locale = null): array
    {
        return $this->translated($locale) + [
            'id' => $this->id,
            'code' => $this->code,
            'category' => $this->category,
            'analyzer' => $this->analyzer,
            'analyzer_version' => $this->analyzer_version,
            'status' => $this->status->value,
            'severity' => $this->severity->value,
            'confidence' => $this->confidence,
            'evidence' => $this->evidence ?? [],
            'affected' => $this->affected,
            'reference' => $this->reference,
            'fingerprint' => $this->fingerprint,
            'detected_at' => $this->detected_at?->toIso8601String(),
        ];
    }
}
