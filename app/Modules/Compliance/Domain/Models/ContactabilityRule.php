<?php

namespace App\Modules\Compliance\Domain\Models;

use App\Modules\Core\Domain\Models\Concerns\HasUuid;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One cell of the contactability matrix. Only status "reviewed" enables contact.
 *
 * @property string $rule allowed_optout|legitimate_interest|consent_required|review_required|blocked
 */
class ContactabilityRule extends Model
{
    use HasUuid;

    public const RULES = ['allowed_optout', 'legitimate_interest', 'consent_required', 'review_required', 'blocked'];

    public const CHANNELS = ['email', 'phone', 'whatsapp', 'linkedin_manual', 'sms'];

    public const RECIPIENT_TYPES = ['generic_corporate', 'named_professional', 'personal', 'any'];

    public const SOURCE_TYPES = ['published_official', 'provider_authorized', 'manual', 'inbound', 'inferred', 'any'];

    public const STATUSES = ['draft', 'reviewed', 'retired'];

    protected $guarded = ['id', 'uuid'];

    protected $casts = ['requirements' => 'array', 'reviewed_at' => 'datetime', 'version' => 'integer', 'retention_days' => 'integer'];

    public function scopeActive(Builder $q): Builder
    {
        return $q->where('status', '!=', 'retired');
    }

    public function reviewer(): BelongsTo
    {
        return $this->belongsTo(config('auth.providers.users.model'), 'reviewed_by');
    }

    /** More specific rows win: exact recipient type and exact source beat "any". */
    public function specificity(): int
    {
        return ($this->recipient_type !== 'any' ? 2 : 0) + ($this->source_type !== 'any' ? 1 : 0);
    }
}
