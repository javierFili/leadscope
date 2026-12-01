<?php

namespace App\Modules\Compliance\Application;

use App\Modules\Compliance\Domain\Contracts\CommunicationEligibilityInterface;
use App\Modules\Compliance\Domain\DTOs\CommunicationContext;
use App\Modules\Compliance\Domain\DTOs\EligibilityResult;
use App\Modules\Compliance\Domain\Enums\EligibilityStatus;
use App\Modules\Compliance\Domain\Models\ConsentRecord;
use App\Modules\Compliance\Domain\Models\LegalReview;
use App\Modules\Compliance\Domain\Models\OptOutRecord;
use App\Modules\Compliance\Domain\Models\SuppressionEntry;
use App\Modules\Core\Support\TextNormalizer;

/**
 * Decides whether a commercial communication may be sent, in this order:
 *  1. a valid address;  2. opt-outs and  3. suppressions — they always win;
 *  4. the contactability matrix (country × channel × recipient type × source): without a
 *     REVIEWED rule for the recipient's country the contact is blocked; "blocked",
 *     "consent_required", "review_required" and "legitimate_interest" rules can never be
 *     relaxed by the global setting below;
 *  5. for "allowed_optout" rules, `email.require_legal_basis` (default off, owner decision
 *     2026-11-18): when on, a documented legal basis is required as before (consent, or a
 *     basis approved in a legal review); finding or verifying an address is never enough.
 */
class CommunicationEligibilityService implements CommunicationEligibilityInterface
{
    public function __construct(private readonly ContactabilityMatrix $matrix) {}

    public function evaluate(CommunicationContext $c): EligibilityResult
    {
        $email = TextNormalizer::normalizeEmail($c->email);
        $checks = [];
        $add = function (string $key, string $label, bool $passed, ?string $detail = null) use (&$checks) {
            $checks[] = compact('key', 'label', 'passed', 'detail');
        };

        $phone = $c->phone ? SuppressionKeys::phone($c->phone, $c->countryCode) : null;
        $profileHash = $c->profileUrl ? SuppressionKeys::profile($c->profileUrl) : null;
        if (! $email && ($c->channel === 'email' || (! $phone && ! $profileHash))) {
            $add('contact_found', 'Contact found', false, $c->channel === 'email' ? 'No valid email address' : 'No phone or profile');

            return new EligibilityResult(EligibilityStatus::Blocked, $checks, [$c->channel === 'email' ? 'No valid recipient email address.' : 'No valid recipient phone or profile.']);
        }
        $domain = $email ? substr(strrchr($email, '@'), 1) : null;

        $optOut = $email ? OptOutRecord::query()->where('email', $email)->where('channel', $c->channel)->latest('requested_at')->first() : null;
        $add('not_opted_out', 'No opt-out request', ! $optOut, $optOut ? 'Opt-out on '.$optOut->requested_at->toDateString().' ('.$optOut->source.')' : null);
        if ($optOut) {
            return new EligibilityResult(EligibilityStatus::OptedOut, $checks, ['The recipient asked not to be contacted.']);
        }

        // Suppression by address, domain, hash (after erasure), phone or public profile; channel null = every channel.
        $suppressed = SuppressionEntry::query()->whereNull('lifted_at')
            ->where(fn ($q) => $q->whereNull('channel')->orWhere('channel', $c->channel))
            ->where(function ($q) use ($email, $domain, $phone, $profileHash) {
                $q->whereRaw('1 = 0');
                if ($email) {
                    $q->orWhere('email', $email)->orWhere('domain', $domain)->orWhere('value_hash', hash('sha256', $email));
                }
                if ($phone) {
                    $q->orWhere('phone_normalized', $phone);
                }
                if ($profileHash) {
                    $q->orWhere('profile_url_hash', $profileHash);
                }
            })
            ->first();
        $add('not_suppressed', 'Not in suppression list', ! $suppressed, $suppressed?->reason);
        if ($suppressed) {
            return new EligibilityResult(EligibilityStatus::Suppressed, $checks, ['Address or domain is in the suppression list.']);
        }

        // 4. Contactability matrix.
        $recipientType = $c->recipientType ?? ($email ? ContactabilityMatrix::classifyEmail($email) : 'any');
        $sourceType = $c->sourceType ?? ContactabilityMatrix::classifySource($c->contactSource);
        $rule = $this->matrix->resolve($c->countryCode, $c->channel, $recipientType, $sourceType);
        if (! $rule) {
            $country = $c->countryCode ? strtoupper($c->countryCode) : null;
            $add('contactability_rule', 'Contactability rule reviewed for the country', false, $country ? "{$country} · {$c->channel} · {$recipientType}" : 'Country of the recipient unknown');
            $reason = match (true) {
                $country === null => 'The country of the recipient is unknown: no contactability rule can be applied.',
                $this->matrix->hasDraft($country, $c->channel) => 'The contactability rule for this country and channel is pending review (Compliance › Matrix).',
                default => 'There is no contactability rule for this country and channel. Add and review one in Compliance › Matrix.',
            };

            return new EligibilityResult(EligibilityStatus::Blocked, $checks, [$reason]);
        }
        $add('contactability_rule', 'Contactability rule reviewed for the country', true, "{$rule->country_code} · {$rule->channel} · {$recipientType} → {$rule->rule}".($rule->legal_reference ? " ({$rule->legal_reference})" : ''));
        $applied = ['uuid' => $rule->uuid, 'country' => $rule->country_code, 'channel' => $rule->channel, 'recipient_type' => $recipientType, 'source_type' => $sourceType, 'rule' => $rule->rule, 'version' => $rule->version, 'legal_reference' => $rule->legal_reference];
        $requirements = $rule->requirements ?? [];
        $result = fn (EligibilityStatus $status, array $reasons = [], ?string $basis = null) => new EligibilityResult($status, $checks, $reasons, $basis, $applied, $requirements);

        if ($rule->rule === 'blocked') {
            return $result(EligibilityStatus::Blocked, ['The contactability rule blocks this channel for this country and type of recipient.']);
        }

        // 5. Global legal-basis setting: only for "allowed_optout" rules, and it can only make things stricter.
        $requireBasis = (bool) settings('email.require_legal_basis', config('compliance.require_legal_basis'));
        if ($rule->rule === 'allowed_optout' && ! $requireBasis) {
            return $result(EligibilityStatus::Eligible, [], 'not_required');
        }
        if (! $email) {
            // Consents and legal reviews are recorded per email address: other channels need an allowed-with-opt-out rule for now.
            return $result(EligibilityStatus::Blocked, ['This channel needs a rule "allowed with opt-out" for this country: documented consent for phone or profiles is not supported yet.']);
        }

        $found = $c->contactSource !== null && $c->contactSource !== '';
        $add('contact_found', 'Contact found (source documented)', $found, $found ? 'Source: '.$c->contactSource.($c->contactFoundAt ? ' · '.$c->contactFoundAt->format('Y-m-d') : '') : 'Contact source not documented');
        $verified = $c->contactVerifiedAt !== null;
        $add('contact_verified', 'Contact verified (technical)', $verified, $verified ? 'Verification does not authorize marketing by itself' : null);

        $consent = ConsentRecord::query()->where('email', $email)->where('channel', $c->channel)->where('purpose', $c->purpose)
            ->whereNull('revoked_at')->where('obtained_at', '<=', now())->latest('obtained_at')->first();
        $add('consent_documented', 'Consent documented', (bool) $consent, $consent ? "{$consent->source} · ".$consent->obtained_at->toDateString() : null);

        $review = LegalReview::query()->where('channel', $c->channel)->where('purpose', $c->purpose)
            ->where(fn ($q) => $q->where('email', $email)->when($c->companyId, fn ($q) => $q->orWhere(fn ($q) => $q->whereNull('email')->where('company_id', $c->companyId))))
            ->latest('id')->first();
        $reviewValid = $review && $review->outcome === 'approved' && (! $review->valid_until || $review->valid_until->endOfDay()->isFuture());
        $add('legal_review', 'Legal review approved', $reviewValid, $review ? "{$review->outcome}".($review->legal_basis ? " · {$review->legal_basis}" : '').($review->valid_until ? ' · until '.$review->valid_until->toDateString() : '') : null);

        $requireReviewWithConsent = (bool) config('compliance.require_legal_review_with_consent');
        $consentOk = $consent && (! $requireReviewWithConsent || $reviewValid);
        $reviewBasisOk = $reviewValid && in_array($review->legal_basis, config('compliance.bases_requiring_review'), true);

        // What each rule accepts as a legal basis.
        [$eligible, $basis] = match ($rule->rule) {
            'consent_required' => [$found && $consentOk, 'consent'],
            'review_required' => [$found && ($reviewValid || $consentOk), $reviewValid ? ($review->legal_basis ?? 'legal_review') : 'consent'],
            'legitimate_interest' => [$found && ($consentOk || ($reviewValid && $review->legal_basis === 'legitimate_interest')), $consentOk ? 'consent' : 'legitimate_interest'],
            default => [$found && ($consentOk || $reviewBasisOk), $consentOk ? 'consent' : $review?->legal_basis],
        };
        if ($eligible) {
            return $result(EligibilityStatus::Eligible, [], $basis);
        }

        $reasons = [];
        if (! $found) {
            $reasons[] = 'The source of the contact must be documented.';
        }
        $reasons[] = match ($rule->rule) {
            'consent_required' => 'Prior consent of the recipient is required in this country for this channel.',
            'review_required' => 'An approved legal review is required in this country for this type of recipient.',
            'legitimate_interest' => 'A documented legitimate-interest assessment (approved legal review with basis "legitimate interest") or consent is required.',
            default => 'No documented consent or legally reviewed basis for commercial communications (GDPR / art. 130 Codice Privacy).',
        };
        if ($review && ! $reviewValid) {
            $reasons[] = $review->outcome === 'rejected' ? 'The legal review rejected this communication.' : 'The legal review has expired.';
        }
        if ($consent && $requireReviewWithConsent && ! $reviewValid) {
            $reasons[] = 'Configuration requires an approved legal review in addition to consent.';
        }

        $status = match (true) {
            ! $found => EligibilityStatus::Blocked,
            $consent !== null => EligibilityStatus::LegalReview,
            $review !== null => EligibilityStatus::LegalReview,
            $verified => EligibilityStatus::ContactVerified,
            default => EligibilityStatus::ContactFound,
        };

        return $result($status, array_values(array_unique($reasons)));
    }
}
