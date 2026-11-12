<?php

namespace App\Modules\Settings\Application;

use App\Modules\Core\Application\Services\AuditLogger;
use App\Modules\Settings\Domain\Models\Setting;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/**
 * Read/write access to non-secret settings with a file-cache layer.
 * Usage: settings('ai.model') or app(SettingsRepository::class)->get('ai.model').
 */
class SettingsRepository
{
    private const CACHE_KEY = 'settings.all.v1';

    /** @var array<string, array<string, mixed>>|null */
    private ?array $loaded = null;

    public function __construct(private readonly AuditLogger $audit) {}

    public function get(string $key, mixed $default = null): mixed
    {
        [$group, $name] = $this->split($key);
        $values = $this->group($group);

        return array_key_exists($name, $values) ? $values[$name] : $default;
    }

    /** @return array<string, mixed> */
    public function group(string $group): array
    {
        $definition = SettingsDefinition::all()[$group] ?? throw new InvalidArgumentException("Unknown settings group [$group]");
        $stored = $this->stored()[$group] ?? [];
        $values = [];
        foreach ($definition as $name => $meta) {
            $values[$name] = array_key_exists($name, $stored) ? $stored[$name] : $meta['default'];
        }

        return $values;
    }

    /** @param array<string, mixed> $values */
    public function updateGroup(string $group, array $values): void
    {
        $definition = SettingsDefinition::all()[$group] ?? throw new InvalidArgumentException("Unknown settings group [$group]");
        $old = $this->group($group);

        DB::transaction(function () use ($group, $values, $definition) {
            foreach ($values as $name => $value) {
                if (! array_key_exists($name, $definition)) {
                    continue;
                }
                Setting::updateOrCreate(['group' => $group, 'key' => $name], ['value' => $value, 'updated_by' => Auth::id()]);
            }
        });

        $this->flush();
        $this->audit->record('settings.updated', 'settings', null, ['group' => $group] + $old, ['group' => $group] + $this->group($group));
    }

    public function flush(): void
    {
        $this->loaded = null;
        Cache::forget(self::CACHE_KEY);
    }

    /** @return array<string, array<string, mixed>> */
    private function stored(): array
    {
        return $this->loaded ??= Cache::rememberForever(self::CACHE_KEY, fn () => Setting::query()->get()
            ->groupBy('group')
            ->map(fn ($rows) => $rows->mapWithKeys(fn (Setting $s) => [$s->key => $s->value])->all())
            ->all());
    }

    /** @return array{0: string, 1: string} */
    private function split(string $key): array
    {
        $parts = explode('.', $key, 2);
        if (count($parts) !== 2) {
            throw new InvalidArgumentException("Setting keys use the form group.name, got [$key]");
        }

        return $parts;
    }
}
