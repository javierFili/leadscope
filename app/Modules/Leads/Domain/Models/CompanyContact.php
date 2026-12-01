<?php

namespace App\Modules\Leads\Domain\Models;

use App\Modules\Leads\Domain\Enums\ContactType;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class CompanyContact extends Model
{
    use HasFactory;

    protected $guarded = ['id'];

    protected $casts = [
        'type' => ContactType::class,
        'is_primary' => 'boolean',
        'verified_at' => 'datetime',
        'obtained_at' => 'datetime',
        'expires_at' => 'datetime',
    ];

    public function person(): BelongsTo
    {
        return $this->belongsTo(CompanyPerson::class, 'company_person_id');
    }

    public function company(): BelongsTo
    {
        return $this->belongsTo(Company::class);
    }
}
