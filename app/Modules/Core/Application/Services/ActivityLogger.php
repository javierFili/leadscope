<?php

namespace App\Modules\Core\Application\Services;

use App\Modules\Core\Domain\Models\ActivityLog;
use App\Modules\Core\Support\CorrelationContext;
use Illuminate\Support\Facades\Auth;

/**
 * Business activity feed (what happened to which company, by whom).
 * Never store secrets or personal data beyond what the feed needs.
 */
class ActivityLogger
{
    public function __construct(private readonly CorrelationContext $correlation) {}

    /**
     * $description is an English template (translation key); $replace fills its
     * :placeholders. It is translated when displayed (Translatable::render).
     *
     * @param  array<string, mixed>  $properties
     * @param  array<string, mixed>  $replace
     */
    public function log(
        string $module,
        string $action,
        string $description,
        ?string $subjectType = null,
        ?int $subjectId = null,
        ?int $companyId = null,
        array $properties = [],
        ?int $userId = null,
        string $level = 'info',
        array $replace = [],
    ): ActivityLog {
        if ($replace) {
            $properties['_replace'] = $replace;
        }

        return ActivityLog::create([
            'user_id' => $userId ?? Auth::id(),
            'module' => $module,
            'action' => $action,
            'level' => $level,
            'description' => mb_substr($description, 0, 500),
            'subject_type' => $subjectType,
            'subject_id' => $subjectId,
            'company_id' => $companyId,
            'properties' => $properties ?: null,
            'correlation_id' => $this->correlation->get(),
        ]);
    }
}
