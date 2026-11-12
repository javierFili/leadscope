<?php

namespace App\Modules\Core\Support;

use Closure;

/**
 * Lets modules contribute lazily-evaluated Inertia shared props (sidebar
 * counters, notifications...) without Core depending on them.
 */
class SharedPropsRegistry
{
    /** @var array<string, Closure> */
    private array $props = [];

    /** @var list<Closure> */
    private array $navCounters = [];

    public function add(string $key, Closure $resolver): void
    {
        $this->props[$key] = $resolver;
    }

    /** @param Closure(): array<string, int> $counter */
    public function addNavCounter(Closure $counter): void
    {
        $this->navCounters[] = $counter;
    }

    /** @return array<string, Closure> */
    public function all(): array
    {
        $props = $this->props;
        if ($this->navCounters) {
            $counters = $this->navCounters;
            $props['navCounts'] = fn () => array_merge(...array_map(fn (Closure $c) => $c(), $counters));
        }

        return $props;
    }
}
