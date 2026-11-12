<?php

namespace App\Modules\Settings\Domain\Models;

use Illuminate\Database\Eloquent\Model;

class Setting extends Model
{
    protected $guarded = ['id'];

    protected $casts = ['value' => 'array'];
}
