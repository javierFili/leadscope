<?php

namespace App\Modules\Discovery\Domain\Models;

use Illuminate\Database\Eloquent\Model;

/** City/town reference row (GeoNames). Used to pick a city and centre the search map. */
class DiscoveryCity extends Model
{
    public $timestamps = false;

    protected $guarded = ['id'];

    protected $casts = ['latitude' => 'float', 'longitude' => 'float', 'population' => 'integer', 'geoname_id' => 'integer'];
}
