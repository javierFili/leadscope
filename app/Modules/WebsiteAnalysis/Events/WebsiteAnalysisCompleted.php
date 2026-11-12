<?php

namespace App\Modules\WebsiteAnalysis\Events;

use App\Modules\WebsiteAnalysis\Domain\Models\WebsiteAnalysis;
use Illuminate\Foundation\Events\Dispatchable;

/** Emitted when an analysis finishes with usable data (completed or partial). */
class WebsiteAnalysisCompleted
{
    use Dispatchable;

    public function __construct(public readonly WebsiteAnalysis $analysis) {}
}
