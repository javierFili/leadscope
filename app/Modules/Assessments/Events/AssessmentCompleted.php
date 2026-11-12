<?php

namespace App\Modules\Assessments\Events;

use App\Modules\Assessments\Domain\Models\Assessment;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

/** Emitted when an assessment finishes with usable results (completed or partially completed). */
class AssessmentCompleted
{
    use Dispatchable, SerializesModels;

    public function __construct(public readonly Assessment $assessment) {}
}
