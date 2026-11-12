<?php

namespace App\Modules\Core\Support;

use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

/**
 * Holds the correlation id used to follow one process across modules,
 * HTTP requests, jobs, integration logs and activity logs.
 */
class CorrelationContext
{
    private ?string $id = null;

    public function get(): string
    {
        return $this->id ??= $this->set((string) Str::uuid());
    }

    public function set(string $id): string
    {
        $this->id = $id;
        Log::shareContext(['correlation_id' => $id]);

        return $id;
    }
}
