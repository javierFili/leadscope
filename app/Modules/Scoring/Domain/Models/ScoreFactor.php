<?php

namespace App\Modules\Scoring\Domain\Models;

use Illuminate\Database\Eloquent\Model;

class ScoreFactor extends Model
{
    public $timestamps = false;

    protected $guarded = ['id'];

    protected $casts = ['value' => 'float', 'contribution' => 'float', 'available' => 'boolean', 'evidence' => 'array', 'confidence' => 'float'];
}
