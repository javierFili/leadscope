<?php

namespace App\Modules\Outreach\Domain\Models;

use App\Modules\Core\Domain\Models\Concerns\HasUuid;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class EmailTemplate extends Model
{
    use HasUuid;

    protected $guarded = ['id', 'uuid'];

    protected $casts = ['active' => 'boolean'];

    public function versions(): HasMany
    {
        return $this->hasMany(EmailTemplateVersion::class)->orderByDesc('version');
    }
}
