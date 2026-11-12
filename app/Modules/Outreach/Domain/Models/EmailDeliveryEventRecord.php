<?php

namespace App\Modules\Outreach\Domain\Models;

use Illuminate\Database\Eloquent\Model;

class EmailDeliveryEventRecord extends Model
{
    public const UPDATED_AT = null;

    protected $table = 'email_delivery_events';

    protected $guarded = ['id'];

    protected $casts = ['cc' => 'array', 'bcc' => 'array', 'details' => 'array', 'created_at' => 'datetime'];
}
