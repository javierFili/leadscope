<?php

namespace App\Modules\WebsiteAnalysis\Domain\Models;

use App\Modules\WebsiteAnalysis\Application\Services\FindingRulesEngine;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class WebsiteFinding extends Model
{
    public const SEVERITY_ORDER = ['critical' => 0, 'high' => 1, 'medium' => 2, 'low' => 3];

    protected $guarded = ['id'];

    protected $casts = ['confidence' => 'float', 'is_reviewed' => 'boolean', 'params' => 'array'];

    /** Title/description/evidence/recommendation translated (rule findings are stored as templates). */
    public function translated(?string $locale = null): array
    {
        $r = fn ($text) => FindingRulesEngine::render($text, $this->params, $locale);
        if ($this->source !== 'rules') {
            return $this->only(['title', 'description', 'evidence', 'recommendation']);
        }

        return ['title' => $r($this->title), 'description' => $r($this->description), 'evidence' => $r($this->evidence), 'recommendation' => $r($this->recommendation)];
    }

    public function analysis(): BelongsTo
    {
        return $this->belongsTo(WebsiteAnalysis::class, 'website_analysis_id');
    }
}
