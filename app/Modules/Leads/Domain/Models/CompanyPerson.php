<?php

namespace App\Modules\Leads\Domain\Models;

use App\Modules\Core\Domain\Models\Concerns\HasUuid;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

/** A person of a company, always with origin, source, date obtained and expiry. Finding a person never implies permission to contact them. */
class CompanyPerson extends Model
{
    use HasUuid, SoftDeletes;

    protected $table = 'company_people';

    protected $guarded = ['id', 'uuid'];

    protected $casts = ['obtained_at' => 'datetime', 'expires_at' => 'datetime', 'verified_at' => 'datetime'];

    public function company(): BelongsTo
    {
        return $this->belongsTo(Company::class);
    }

    public function contacts(): HasMany
    {
        return $this->hasMany(CompanyContact::class, 'company_person_id');
    }

    public function isContactable(): bool
    {
        return in_array($this->contact_restriction, [null, 'none'], true) && ! $this->trashed();
    }
}
