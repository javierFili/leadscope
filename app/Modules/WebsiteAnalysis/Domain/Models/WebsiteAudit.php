<?php

namespace App\Modules\WebsiteAnalysis\Domain\Models;

use Illuminate\Database\Eloquent\Model;

class WebsiteAudit extends Model
{
    public $timestamps = false;

    protected $guarded = ['id'];

    protected $casts = ['score' => 'float', 'weight' => 'float', 'passed' => 'boolean'];
}
