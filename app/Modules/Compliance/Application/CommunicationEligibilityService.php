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
 * Decides whether a commercial communication may be sent. Opt-outs and
 * suppressions always win. When `email.require_legal_basis` is enabled
 * (GDPR + art. 130 Codice Privacy) finding or verifying an address never makes
 * it eligible: a documented legal basis is required (consent, or a basis
 * approved in a legal review). When disabled (default) no basis is required.
 */
class CommunicationEligibilityService implements CommunicationEligibilityInterface
{
    public function evaluate(CommunicationContext $c): EligibilityResult
    {
        $email = TextNormalizer::normalizeEmail($c->email);
        $checks = [];
        $add = function (string $key, string $label, bool $passed, ?string $detail = null) use (&$checks) {
            $checks[] = compact('key', 'label', 'passed', 'detail');
        };

        if (! $email) {
            $add('contact_found', 'Contact found', false, 'No valid email address');

            return new EligibilityResult(EligibilityStatus::Blocked, $checks, ['No valid recipient email address.']);
        }
        $domain = substr(strrchr($email, '@'), 1);

        $optOut = OptOutRecord::query()->where('email', $email)->where('channel', $c->channel)->latest('requested_at')->first();
        $add('not_opted_out', 'No opt-out request', ! $optOut, $optOut ? 'Opt-out on '.$optOut->requested_at->toDateString().' ('.$optOut->source.')' : null);
        if ($optOut) {
            return new EligibilityResult(EligibilityStatus::OptedOut, $checks, ['The recipient asked not to be contacted.']);
        }

        $suppressed = SuppressionEntry::query()->whereNull('lifted_at')->where(fn ($q) => $q->where('email', $email)->orWhere('domain', $domain))->first();
        $add('not_suppressed', 'Not in suppression list', ! $suppressed, $suppressed?->reason);
        if ($suppressed) {
            return new EligibilityResult(EligibilityStatus::Suppressed, $checks, ['Address or domain is in the suppression list.']);
        }

        // Legal-basis requirement disabled (Settings › Email): opt-outs and suppressions above still apply.
        if (! (bool) settings('email.require_legal_basis', config('compliance.require_legal_basis'))) {
            return new EligibilityResult(EligibilityStatus::Eligible, $checks, [], 'not_required');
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
        $reviewBasisOk = $reviewValid && in_array($review->legal_basis, config('compliance.bases_requiring_review'), true);

        if ($found && $consent && (! $requireReviewWithConsent || $reviewValid)) {
            return new EligibilityResult(EligibilityStatus::Eligible, $checks, [], 'consent');
        }
        if ($found && $reviewBasisOk) {
            return new EligibilityResult(EligibilityStatus::Eligible, $checks, [], $review->legal_basis);
        }

        $reasons = [];
        if (! $found) {
            $reasons[] = 'The source of the contact must be documented.';
        }
        if (! $consent && ! $reviewBasisOk) {
            $reasons[] = 'No documented consent or legally reviewed basis for commercial communications (GDPR / art. 130 Codice Privacy).';
        }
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

        return new EligibilityResult($status, $checks, $reasons);
    }
}
