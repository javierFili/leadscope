<?php

namespace App\Modules\AIAnalysis\Domain\Models;

use Illuminate\Database\Eloquent\Model;

class AiAnalysisResult extends Model
{
    protected $guarded = ['id'];

    protected $casts = ['result' => 'array', 'discarded_items' => 'array', 'validated_at' => 'datetime'];
}
