<?php

namespace App\Modules\AIAnalysis\Domain\Models;

use Illuminate\Database\Eloquent\Model;

class AiPromptVersion extends Model
{
    protected $guarded = ['id'];

    protected $casts = ['schema' => 'array', 'is_active' => 'boolean'];
}
