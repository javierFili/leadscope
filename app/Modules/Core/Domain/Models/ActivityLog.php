<?php

namespace App\Modules\Core\Domain\Models;

use App\Modules\Core\Support\Translatable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ActivityLog extends Model
{
    public const UPDATED_AT = null;

    protected $guarded = ['id'];

    protected $casts = ['properties' => 'array', 'created_at' => 'datetime'];

    /** Description translated into the current locale. */
    public function displayDescription(?string $locale = null): string
    {
        return (string) Translatable::render($this->description, $locale, $this->properties['_replace'] ?? []);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(config('auth.providers.users.model'));
    }
}
