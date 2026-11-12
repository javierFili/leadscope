<?php

namespace App\Modules\Discovery\Domain\Enums;

enum DiscoveryRunStatus: string
{
    case Queued = 'queued';
    case Running = 'running';
    case Completed = 'completed';
    case Partial = 'partial';   // finished with some failed pages
    case Failed = 'failed';

    public function isFinished(): bool
    {
        return in_array($this, [self::Completed, self::Partial, self::Failed], true);
    }
}
