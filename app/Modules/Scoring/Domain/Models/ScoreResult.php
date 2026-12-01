<?php

namespace App\Modules\Scoring\Domain\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class ScoreResult extends Model
{
    protected $guarded = ['id'];

    protected $casts = ['reasons' => 'array', 'coverage' => 'float', 'calculated_at' => 'datetime', 'missing' => 'array', 'confidence' => 'float', 'is_latest' => 'boolean'];

    public function factors(): HasMany
    {
        return $this->hasMany(ScoreFactor::class);
    }
}
