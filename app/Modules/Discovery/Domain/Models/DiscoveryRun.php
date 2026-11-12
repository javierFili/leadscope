<?php

namespace App\Modules\Discovery\Domain\Models;

use App\Modules\Core\Domain\Models\Concerns\HasUuid;
use App\Modules\Discovery\Domain\DTOs\DiscoveryCriteria;
use App\Modules\Discovery\Domain\Enums\DiscoveryRunStatus;
use App\Modules\Users\Domain\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class DiscoveryRun extends Model
{
    use HasUuid;

    protected $guarded = ['id', 'uuid'];

    protected $casts = [
        'criteria' => 'array',
        'status' => DiscoveryRunStatus::class,
        'started_at' => 'datetime',
        'finished_at' => 'datetime',
    ];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function queries(): HasMany
    {
        return $this->hasMany(DiscoveryQuery::class);
    }

    public function results(): HasMany
    {
        return $this->hasMany(DiscoveryResultItem::class);
    }

    public function criteria(): DiscoveryCriteria
    {
        return DiscoveryCriteria::fromArray($this->criteria);
    }
}
