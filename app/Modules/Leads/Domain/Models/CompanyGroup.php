<?php

namespace App\Modules\Leads\Domain\Models;

use App\Modules\Core\Domain\Models\Concerns\HasUuid;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** Companies of the same group/brand, always confirmed by a person. */
class CompanyGroup extends Model
{
    use HasUuid;

    protected $guarded = ['id', 'uuid'];

    public function companies(): HasMany
    {
        return $this->hasMany(Company::class, 'group_id');
    }
}
