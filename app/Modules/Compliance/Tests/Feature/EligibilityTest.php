<?php

namespace App\Modules\Compliance\Tests\Feature;

use App\Modules\Compliance\Application\ComplianceService;
use App\Modules\Compliance\Application\UnsubscribeLinks;
use App\Modules\Compliance\Domain\Contracts\CommunicationEligibilityInterface;
use App\Modules\Compliance\Domain\DTOs\CommunicationContext;
use App\Modules\Compliance\Domain\DTOs\EligibilityResult;
use App\Modules\Compliance\Domain\Enums\EligibilityStatus;
use App\Modules\Compliance\Domain\Models\ContactabilityRule;
use App\Modules\Compliance\Domain\Models\SuppressionEntry;
use App\Modules\Core\Domain\Enums\Role;
use App\Modules\Core\Domain\Exceptions\BusinessRuleException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class EligibilityTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        // Most tests cover the strict mode (documented legal basis required).
        config(['compliance.require_legal_basis' => true]);
        $this->allowContact('IT');
    }

    private function evaluate(?string $email = 'owner@trattoria.example', ?string $source = 'Website contact page', bool $verified = false, ?int $companyId = null): EligibilityResult
    {
        return app(CommunicationEligibilityInterface::class)->evaluate(new CommunicationContext($email, $companyId, contactSource: $source, contactFoundAt: now(), contactVerifiedAt: $verified ? now() : null, countryCode: 'IT'));
    }

    private function service(): ComplianceService
    {
        $this->actingAsRole(Role::Reviewer);

        return app(ComplianceService::class);
    }

    public function test_found_or_verified_contact_is_never_enough(): void
    {
        $this->assertSame(EligibilityStatus::Blocked, $this->evaluate(null)->status);
        $this->assertSame(EligibilityStatus::Blocked, $this->evaluate('owner@trattoria.example', null)->status);
        $this->assertSame(EligibilityStatus::ContactFound, $this->evaluate()->status);
        $verified = $this->evaluate(verified: true);
        $this->assertSame(EligibilityStatus::ContactVerified, $verified->status);
        $this->assertFalse($verified->eligible());
        $this->assertStringContainsString('art. 130', implode(' ', $verified->reasons));
    }

    public function test_without_legal_basis_requirement_any_valid_address_is_eligible(): void
    {
        config(['compliance.require_legal_basis' => false]);
        $r = $this->evaluate(source: null);
        $this->assertTrue($r->eligible());
        $this->assertSame('not_required', $r->legalBasis);
        $this->assertSame(EligibilityStatus::Blocked, $this->evaluate(null)->status);
    }

    public function test_without_legal_basis_requirement_opt_outs_and_suppressions_still_block(): void
    {
        config(['compliance.require_legal_basis' => false]);
        $s = $this->service();
        $s->recordOptOut('owner@trattoria.example', 'Phone call');
        $this->assertSame(EligibilityStatus::OptedOut, $this->evaluate()->status);

        $s->suppress(null, 'blocked.example', 'Asked by owner');
        $this->assertSame(EligibilityStatus::Suppressed, $this->evaluate('info@blocked.example')->status);
    }

    public function test_documented_consent_makes_it_eligible_until_revoked(): void
    {
        $consent = $this->service()->recordConsent(['email' => 'Owner@Trattoria.example', 'purpose' => 'commercial_outreach', 'source' => 'Signed form at fair', 'obtained_at' => now()->subDay(), 'evidence' => 'Paper form #123 archived']);
        $r = $this->evaluate();
        $this->assertTrue($r->eligible());
        $this->assertSame('consent', $r->legalBasis);

        app(ComplianceService::class)->revokeConsent($consent, 'Asked by phone');
        $this->assertFalse($this->evaluate()->eligible());
    }

    public function test_config_can_require_review_in_addition_to_consent(): void
    {
        config(['compliance.require_legal_review_with_consent' => true]);
        $this->service()->recordConsent(['email' => 'owner@trattoria.example', 'purpose' => 'commercial_outreach', 'source' => 'Form', 'obtained_at' => now()->subDay(), 'evidence' => 'Signed form archived']);
        $this->assertSame(EligibilityStatus::LegalReview, $this->evaluate()->status);
    }

    public function test_legal_review_with_valid_basis(): void
    {
        $s = $this->service();
        $s->recordLegalReview(['email' => 'owner@trattoria.example', 'purpose' => 'commercial_outreach', 'outcome' => 'rejected', 'notes' => 'No relationship with the company']);
        $this->assertSame(EligibilityStatus::LegalReview, $this->evaluate()->status);
        $this->assertStringContainsString('rejected', implode(' ', $this->evaluate()->reasons));

        $s->recordLegalReview(['email' => 'owner@trattoria.example', 'purpose' => 'commercial_outreach', 'outcome' => 'approved', 'legal_basis' => 'soft_spam', 'notes' => 'Existing customer: invoice 2025/44']);
        $r = $this->evaluate();
        $this->assertTrue($r->eligible());
        $this->assertSame('soft_spam', $r->legalBasis);

        $this->expectException(BusinessRuleException::class);
        $s->recordLegalReview(['email' => 'x@y.example', 'purpose' => 'commercial_outreach', 'outcome' => 'approved', 'notes' => 'missing basis here']);
    }

    public function test_company_level_review_and_expiry(): void
    {
        $s = $this->service();
        $review = $s->recordLegalReview(['company_id' => 77, 'purpose' => 'commercial_outreach', 'outcome' => 'approved', 'legal_basis' => 'legitimate_interest', 'notes' => 'Assessment LIA-2026-07 documented']);
        $this->assertTrue($this->evaluate(companyId: 77)->eligible());
        $this->assertFalse($this->evaluate(companyId: 78)->eligible());

        $review->update(['valid_until' => now()->subDay()]);
        $this->assertStringContainsString('expired', implode(' ', $this->evaluate(companyId: 77)->reasons));
    }

    public function test_suppression_and_opt_out_always_win(): void
    {
        $s = $this->service();
        $s->recordConsent(['email' => 'owner@trattoria.example', 'purpose' => 'commercial_outreach', 'source' => 'Form', 'obtained_at' => now()->subDay(), 'evidence' => 'Signed form archived']);

        $entry = $s->suppress(null, 'trattoria.example', 'Complaint from the domain owner');
        $this->assertSame(EligibilityStatus::Suppressed, $this->evaluate()->status);
        $s->liftSuppression($entry, 'Resolved');
        $this->assertTrue($this->evaluate()->eligible());

        $s->recordOptOut('owner@trattoria.example', 'manual', notes: 'Phone call');
        $this->assertSame(EligibilityStatus::OptedOut, $this->evaluate()->status);
        $optOutSuppression = SuppressionEntry::where('source', 'opt_out')->first();
        $this->expectException(BusinessRuleException::class);
        $s->liftSuppression($optOutSuppression, 'try');
    }

    private function inCountry(?string $country, string $email = 'owner@empresa.example', string $channel = 'email'): EligibilityResult
    {
        return app(CommunicationEligibilityInterface::class)->evaluate(new CommunicationContext($email, null, contactSource: 'website — /contacto', channel: $channel, countryCode: $country));
    }

    public function test_unknown_country_or_missing_reviewed_rule_blocks_even_without_legal_basis_requirement(): void
    {
        config(['compliance.require_legal_basis' => false]);
        $this->assertSame(EligibilityStatus::Blocked, $this->inCountry(null)->status);
        $this->assertStringContainsString('unknown', implode(' ', $this->inCountry(null)->reasons));

        $this->assertSame(EligibilityStatus::Blocked, $this->inCountry('PE')->status);
        $this->assertStringContainsString('no contactability rule', implode(' ', $this->inCountry('PE')->reasons));

        $draft = $this->allowContact('PE', status: 'draft');
        $this->assertSame(EligibilityStatus::Blocked, $this->inCountry('PE')->status);
        $this->assertStringContainsString('pending review', implode(' ', $this->inCountry('PE')->reasons));

        $draft->update(['status' => 'retired']);
        $this->assertFalse($this->inCountry('pe')->eligible());
        // A reviewed email rule does not open other channels.
        $this->assertFalse($this->inCountry('IT', channel: 'whatsapp')->eligible());
    }

    public function test_reviewed_rule_is_recorded_in_the_result(): void
    {
        config(['compliance.require_legal_basis' => false]);
        $r = $this->inCountry('it');
        $this->assertTrue($r->eligible());
        $this->assertSame('IT', $r->rule['country']);
        $this->assertSame('allowed_optout', $r->rule['rule']);
        $this->assertSame('named_professional', $r->rule['recipient_type']);
        $this->assertSame('published_official', $r->rule['source_type']);
        $this->assertTrue($r->requirements['unsubscribe']);
        $this->assertArrayHasKey('rule', $r->toArray());
    }

    public function test_global_setting_never_relaxes_stricter_rules(): void
    {
        config(['compliance.require_legal_basis' => false]);
        $this->allowContact('ES', 'consent_required');
        $this->assertSame(EligibilityStatus::ContactFound, $this->inCountry('ES')->status);
        $this->assertStringContainsString('Prior consent', implode(' ', $this->inCountry('ES')->reasons));

        $this->service()->recordConsent(['email' => 'owner@empresa.example', 'purpose' => 'commercial_outreach', 'source' => 'Form', 'obtained_at' => now()->subDay(), 'evidence' => 'Signed form archived']);
        $this->assertSame('consent', $this->inCountry('ES')->legalBasis);

        $this->allowContact('CL', 'review_required');
        $this->assertFalse($this->inCountry('CL', 'otro@empresa.example')->eligible());
        $this->allowContact('BR', 'blocked');
        $this->assertSame(EligibilityStatus::Blocked, $this->inCountry('BR')->status);
    }

    public function test_more_specific_and_newer_rules_win(): void
    {
        config(['compliance.require_legal_basis' => false]);
        $this->allowContact('MX', 'allowed_optout', recipientType: 'generic_corporate');
        $this->allowContact('MX', 'consent_required', recipientType: 'any');
        $this->assertTrue($this->inCountry('MX', 'info@empresa.example')->eligible());       // generic mailbox → specific row
        $this->assertFalse($this->inCountry('MX', 'juan.perez@empresa.example')->eligible()); // named person → "any" row
        $this->assertFalse($this->inCountry('MX', 'juan@gmail.com')->eligible());

        ContactabilityRule::create(['country_code' => 'MX', 'channel' => 'email', 'recipient_type' => 'any', 'source_type' => 'any', 'rule' => 'allowed_optout', 'status' => 'reviewed', 'version' => 2]);
        $this->assertTrue($this->inCountry('MX', 'juan.perez@empresa.example')->eligible());
    }

    public function test_channel_specific_suppression(): void
    {
        config(['compliance.require_legal_basis' => false]);
        SuppressionEntry::create(['email' => 'owner@empresa.example', 'channel' => 'phone', 'reason' => 'Asked by phone', 'source' => 'manual']);
        $this->assertTrue($this->inCountry('IT')->eligible());
        SuppressionEntry::create(['value_hash' => hash('sha256', 'owner@empresa.example'), 'reason' => 'Erased, keep blocking', 'source' => 'manual']);
        $this->assertSame(EligibilityStatus::Suppressed, $this->inCountry('IT')->status);
    }

    public function test_signed_unsubscribe_flow(): void
    {
        $link = app(UnsubscribeLinks::class)->for('owner@trattoria.example', 5);
        $this->get($link)->assertOk()->assertSee('Conferma cancellazione')->assertDontSee('owner@trattoria.example');
        $this->post($link)->assertOk()->assertSee('Richiesta registrata');
        $this->assertDatabaseHas('opt_out_records', ['email' => 'owner@trattoria.example', 'source' => 'unsubscribe_link', 'company_id' => 5]);
        $this->assertSame(EligibilityStatus::OptedOut, $this->evaluate()->status);

        $this->get('/unsubscribe?t=forged')->assertForbidden(); // invalid signature
    }

    public function test_api_permissions_and_validation(): void
    {
        $this->actingAsRole(Role::Analyst);
        $this->postJson('/api/v1/compliance/check', ['email' => 'a@b.example'])->assertOk()->assertJsonPath('data.eligible', false);
        $this->postJson('/api/v1/compliance/consents', ['email' => 'a@b.example'])->assertForbidden();
        $this->getJson('/api/v1/compliance/consents')->assertOk();

        $this->actingAsRole(Role::Reviewer);
        $this->postJson('/api/v1/compliance/consents', ['email' => 'a@b.example', 'purpose' => 'commercial_outreach', 'source' => 'x', 'obtained_at' => now()->addDay()->toDateString(), 'evidence' => 'short'])
            ->assertUnprocessable()->assertJsonValidationErrors(['obtained_at', 'evidence']);
        $this->postJson('/api/v1/compliance/suppressions', ['domain' => 'spam.example', 'reason' => 'Do not contact'])->assertCreated();
        $this->getJson('/api/v1/compliance/suppressions')->assertJsonPath('data.0.domain', 'spam.example');
        $this->get('/compliance')->assertOk();
    }
}
