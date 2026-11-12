<?php

namespace App\Modules\AIAnalysis\Events;

use App\Modules\AIAnalysis\Domain\Models\AiAnalysis;
use Illuminate\Foundation\Events\Dispatchable;

class AiAnalysisCompleted
{
    use Dispatchable;

    public function __construct(public readonly AiAnalysis $analysis) {}
}
