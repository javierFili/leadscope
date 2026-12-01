<?php

namespace App\Modules\Compliance\Application;

use App\Modules\Compliance\Domain\Models\ConsentRecord;
use App\Modules\Compliance\Domain\Models\LegalReview;
use App\Modules\Compliance\Domain\Models\OptOutRecord;
use App\Modules\Compliance\Domain\Models\SuppressionEntry;
use App\Modules\Core\Application\Services\ActivityLogger;
use App\Modules\Core\Application\Services\AuditLogger;
use App\Modules\Core\Domain\Exceptions\BusinessRuleException;
use App\Modules\Core\Support\TextNormalizer;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

class ComplianceService
{
    public function __construct(private readonly AuditLogger $audit, private readonly ActivityLogger $activity) {}

    /** @param array<string, mixed> $data */
    public function recordConsent(array $data): ConsentRecord
    {
        $consent = ConsentRecord::create([
            'email' => $this->email($data['email']), 'company_id' => $data['company_id'] ?? null,
            'channel' => $data['channel'] ?? 'email', 'purpose' => $data['purpose'], 'legal_basis' => 'consent',
            'source' => $data['source'], 'obtained_at' => $data['obtained_at'], 'evidence' => $data['evidence'], 'recorded_by' => Auth::id(),
        ]);
        $this->audit->record('compliance.consent_recorded', 'consent_record', $consent->id, [], $consent->only(['email', 'purpose', 'source', 'obtained_at']));
        $this->activity->log('Compliance', 'consent.recorded', 'Consent recorded for :email', 'consent_record', $consent->id, $consent->company_id, replace: ['email' => $consent->email]);

        return $consent;
    }

    public function revokeConsent(ConsentRecord $consent, string $reason): ConsentRecord
    {
        if ($consent->revoked_at) {
            throw new BusinessRuleException('Consent already revoked.');
        }
        $consent->update(['revoked_at' => now(), 'revocation_reason' => $reason]);
        $this->audit->record('compliance.consent_revoked', 'consent_record', $consent->id, [], ['reason' => $reason]);

        return $consent;
    }

    /** @param array<string, mixed> $data */
    public function recordLegalReview(array $data): LegalReview
    {
        if (($data['outcome'] ?? null) === 'approved' && empty($data['legal_basis'])) {
            throw new BusinessRuleException('An approved review must state the legal basis.');
        }
        $review = LegalReview::create([
            'email' => isset($data['email']) ? $this->email($data['email']) : null, 'company_id' => $data['company_id'] ?? null,
            'channel' => $data['channel'] ?? 'email', 'purpose' => $data['purpose'], 'outcome' => $data['outcome'],
            'legal_basis' => $data['legal_basis'] ?? null, 'notes' => $data['notes'],
            'valid_until' => $data['valid_until'] ?? now()->addDays((int) config('compliance.legal_review_validity_days'))->toDateString(),
            'reviewer_id' => Auth::id(),
        ]);
        $this->audit->record('compliance.legal_review', 'legal_review', $review->id, [], $review->only(['email', 'company_id', 'outcome', 'legal_basis', 'valid_until']));
        $this->activity->log('Compliance', 'legal_review.recorded', $review->email ? 'Legal review :outcome for :email' : 'Legal review :outcome', 'legal_review', $review->id, $review->company_id, replace: ['outcome' => ['t' => $review->outcome], 'email' => $review->email]);

        return $review;
    }

    /** Email, domain, phone or public profile; $channel null = every channel. */
    public function suppress(?string $email, ?string $domain, string $reason, string $source = 'manual', ?string $phone = null, ?string $profileUrl = null, ?string $channel = null, ?string $country = null): SuppressionEntry
    {
        $email = $email ? $this->email($email) : null;
        $domain = $domain ? strtolower(trim($domain)) : null;
        $phone = $phone ? SuppressionKeys::phone($phone, $country) : null;
        $profileHash = $profileUrl ? SuppressionKeys::profile($profileUrl) : null;
        if (! $email && ! $domain && ! $phone && ! $profileHash) {
            throw new BusinessRuleException('Provide an email, a domain, a phone or a profile to suppress.');
        }
        $entry = SuppressionEntry::create(['email' => $email, 'domain' => $domain, 'phone_normalized' => $phone, 'profile_url_hash' => $profileHash, 'channel' => $channel,
            'reason' => $reason, 'source' => $source, 'created_by' => Auth::id()]);
        $this->audit->record('compliance.suppressed', 'suppression_entry', $entry->id, [], $entry->only(['email', 'domain', 'phone_normalized', 'channel', 'reason', 'source']));

        return $entry;
    }

    public function liftSuppression(SuppressionEntry $entry, string $reason): SuppressionEntry
    {
        if ($entry->source === 'opt_out') {
            throw new BusinessRuleException('Suppressions created by an opt-out cannot be lifted.');
        }
        $entry->update(['lifted_at' => now(), 'lifted_by' => Auth::id(), 'lift_reason' => $reason]);
        $this->audit->record('compliance.suppression_lifted', 'suppression_entry', $entry->id, [], ['reason' => $reason]);

        return $entry;
    }

    /** Opt-outs are permanent: they also create a non-liftable suppression entry. */
    public function recordOptOut(string $email, string $source, ?int $companyId = null, ?string $notes = null, ?string $ip = null): OptOutRecord
    {
        $email = $this->email($email);

        return DB::transaction(function () use ($email, $source, $companyId, $notes, $ip) {
            $record = OptOutRecord::create([
                'email' => $email, 'company_id' => $companyId, 'channel' => 'email', 'source' => $source, 'notes' => $notes,
                'ip_address' => $ip, 'recorded_by' => Auth::id(), 'requested_at' => now(),
            ]);
            if (! SuppressionEntry::where('email', $email)->where('source', 'opt_out')->exists()) {
                SuppressionEntry::create(['email' => $email, 'reason' => 'Opt-out request', 'source' => 'opt_out', 'created_by' => Auth::id()]);
            }
            $this->audit->record('compliance.opt_out', 'opt_out_record', $record->id, [], ['email' => $email, 'source' => $source]);
            $this->activity->log('Compliance', 'opt_out.recorded', 'Opt-out recorded for :email (:source)', 'opt_out_record', $record->id, $companyId, level: 'warning', replace: ['email' => $email, 'source' => ['t' => $source]]);

            return $record;
        });
    }

    private function email(string $email): string
    {
        return TextNormalizer::normalizeEmail($email) ?? throw new BusinessRuleException('Invalid email address.');
    }
}
