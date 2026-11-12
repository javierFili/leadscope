<?php

namespace App\Modules\WebsiteAnalysis\Domain\Models;

use Illuminate\Database\Eloquent\Model;

class WebsiteMetric extends Model
{
    public $timestamps = false;

    protected $guarded = ['id'];

    protected $casts = ['value' => 'float'];
}
