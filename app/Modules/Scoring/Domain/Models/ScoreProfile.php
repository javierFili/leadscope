<?php

namespace App\Modules\Scoring\Domain\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class ScoreProfile extends Model
{
    protected $guarded = ['id'];

    public function rules(): HasMany
    {
        return $this->hasMany(ScoreRule::class)->orderBy('id');
    }

    /** @return array<string, int> factor => weight */
    public function weights(): array
    {
        return $this->rules->pluck('weight', 'factor')->map(fn ($w) => (int) $w)->all();
    }
}
