<?php

namespace App\Modules\Core\Domain\Models\Concerns;

use Illuminate\Support\Str;

/** Public identifier for URLs/API; the numeric id stays internal. */
trait HasUuid
{
    public static function bootHasUuid(): void
    {
        static::creating(function ($model) {
            if (empty($model->uuid)) {
                $model->uuid = (string) Str::uuid();
            }
        });
    }

    public function getRouteKeyName(): string
    {
        return 'uuid';
    }
}
