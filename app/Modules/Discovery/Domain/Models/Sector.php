<?php

namespace App\Modules\Discovery\Domain\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Sector extends Model
{
    protected $guarded = ['id'];

    protected $casts = ['google_types' => 'array', 'search_terms' => 'array', 'ciiu_codes' => 'array', 'icp_fit' => 'integer', 'active' => 'boolean'];

    public function parent(): BelongsTo
    {
        return $this->belongsTo(self::class, 'parent_id');
    }

    public function children(): HasMany
    {
        return $this->hasMany(self::class, 'parent_id')->orderBy('sort');
    }

    /** Search terms for a language, falling back to Spanish, then English, then the name. @return list<string> */
    public function termsFor(string $language): array
    {
        $terms = $this->search_terms ?? [];

        return array_values($terms[$language] ?? $terms['es'] ?? $terms['en'] ?? [$this->name_es]);
    }

    public function name(?string $locale = null): string
    {
        return ($locale ?? app()->getLocale()) === 'es' ? $this->name_es : $this->name_en;
    }
}
