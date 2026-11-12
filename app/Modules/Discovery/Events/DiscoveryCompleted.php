<?php

namespace App\Modules\Discovery\Events;

use App\Modules\Discovery\Domain\Models\DiscoveryRun;
use Illuminate\Foundation\Events\Dispatchable;

class DiscoveryCompleted
{
    use Dispatchable;

    /** @param list<int> $createdCompanyIds */
    public function __construct(public readonly DiscoveryRun $run, public readonly array $createdCompanyIds) {}
}
