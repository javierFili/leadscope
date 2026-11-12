<?php

namespace App\Modules\WebsiteAnalysis\Domain\Enums;

enum AnalysisStatus: string
{
    case Queued = 'queued';
    case Running = 'running';
    case Completed = 'completed';
    case Partial = 'partial';
    case Failed = 'failed';

    public function isFinished(): bool
    {
        return in_array($this, [self::Completed, self::Partial, self::Failed], true);
    }
}
