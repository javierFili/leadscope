<?php

namespace App\Modules\Outreach\Domain\Models;

use App\Modules\Core\Domain\Models\Concerns\HasUuid;
use App\Modules\Leads\Domain\Models\Company;
use App\Modules\Leads\Domain\Models\CompanyContact;
use App\Modules\Outreach\Domain\Enums\EmailStatus;
use App\Modules\Users\Domain\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class EmailDraft extends Model
{
    use HasUuid;

    protected $guarded = ['id', 'uuid'];

    protected $casts = [
        'status' => EmailStatus::class,
        'cc' => 'array',
        'bcc' => 'array',
        'last_eligibility' => 'array',
        'submitted_at' => 'datetime',
        'approved_at' => 'datetime',
        'eligibility_checked_at' => 'datetime',
    ];

    public function company(): BelongsTo
    {
        return $this->belongsTo(Company::class)->withTrashed();
    }

    public function contact(): BelongsTo
    {
        return $this->belongsTo(CompanyContact::class, 'company_contact_id');
    }

    public function template(): BelongsTo
    {
        return $this->belongsTo(EmailTemplate::class, 'email_template_id');
    }

    public function versions(): HasMany
    {
        return $this->hasMany(EmailDraftVersion::class)->orderByDesc('version');
    }

    public function approvals(): HasMany
    {
        return $this->hasMany(EmailApproval::class)->latest('id');
    }

    public function attachments(): HasMany
    {
        return $this->hasMany(EmailAttachment::class);
    }

    public function deliveries(): HasMany
    {
        return $this->hasMany(EmailDelivery::class)->latest('id');
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function updater(): BelongsTo
    {
        return $this->belongsTo(User::class, 'updated_by');
    }

    public function approver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'approved_by');
    }
}
