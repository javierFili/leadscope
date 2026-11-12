<?php

namespace App\Modules\Compliance\Domain\Models;

use App\Modules\Core\Domain\Models\Concerns\HasUuid;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class LegalReview extends Model
{
    use HasUuid;

    protected $table = 'legal_reviews';

    protected $guarded = ['id'];

    protected $casts = [
        'obtained_at' => 'datetime', 'revoked_at' => 'datetime', 'valid_until' => 'date',
        'lifted_at' => 'datetime', 'requested_at' => 'datetime',
    ];

    public function actor(): BelongsTo
    {
        return $this->belongsTo(config('auth.providers.users.model'), match (static::class) {
            ConsentRecord::class, OptOutRecord::class => 'recorded_by',
            LegalReview::class => 'reviewer_id',
            default => 'created_by',
        });
    }
}
