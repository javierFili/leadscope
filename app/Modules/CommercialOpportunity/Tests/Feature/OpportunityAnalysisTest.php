<?php

namespace App\Modules\CommercialOpportunity\Tests\Feature;

use App\Modules\AIAnalysis\Domain\Models\AiAnalysis;
use App\Modules\AIAnalysis\Tests\ClaudeFixtures;
use App\Modules\Assessments\Tests\AssessmentFixtures;
use App\Modules\Assessments\Tests\RunsAssessments;
use App\Modules\CommercialOpportunity\Application\OpportunityAnalysisService;
use App\Modules\CommercialOpportunity\Domain\Models\CommercialService;
use App\Modules\CommercialOpportunity\Domain\Models\OpportunityAnalysis;
use App\Modules\CommercialOpportunity\Domain\Models\SignalDefinition;
use App\Modules\Core\Domain\Enums\Role;
use App\Modules\Leads\Domain\Models\Company;
use App\Modules\SecurityAssessment\Domain\DTOs\DnsAnswer;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Sleep;
use Tests\TestCase;

class OpportunityAnalysisTest extends TestCase
{
    use AssessmentFixtures, ClaudeFixtures, RefreshDatabase, RunsAssessments;

    protected function setUp(): void
    {
        parent::setUp();
        Sleep::fake();
        $this->fakeSecureNetwork();
        // Weak e-mail domain protection: no SPF/DMARC.
        $this->fakeDnsRecords(['A trattoria.example' => DnsAnswer::found([['ip' => '93.184.216.34']]), 'MX trattoria.example' => DnsAnswer::found([['target' => 'mx.trattoria.example', 'pri' => 10]])]);
    }

    private string $siteHtml = '';

    private function poorSiteAnalyzed(array $attrs = []): Company
    {
        $this->siteHtml = self::poorHtml();
        Http::fake([
            'http://www.trattoria.example*' => Http::response('', 301, ['Location' => 'https://www.trattoria.example/']),
            'https://www.trattoria.example/robots.txt' => Http::response('', 404),
            'https://www.trattoria.example/sitemap.xml' => Http::response('', 404),
            'https://www.trattoria.example/.well-known/*' => Http::response('', 404),
            'https://www.trattoria.example*' => fn () => Http::response($this->siteHtml, 200, ['Content-Type' => 'text/html', 'X-Powered-By' => 'PHP/7.4.3']),
            'api.anthropic.com/*' => Http::response(self::claudeMessage(self::commercialSummary())),
        ]);
        $company = $this->company($attrs + ['email' => 'info@trattoria.example']);
        $this->runAssessment($company, 'security');
        $this->runAssessment($company, 'technical');

        return $company->fresh();
    }

    public static function commercialSummary(): array
    {
        return [
            'summary' => 'La trattoria ha un sito poco adatto ai dispositivi mobili e senza prenotazioni online.',
            'business_profile' => 'Ristorante a Roma.',
            'problems' => [
                ['title' => 'Nessuna prenotazione online', 'explanation' => 'Non è presente un percorso di prenotazione.', 'evidence_refs' => ['signal.no_online_booking', 'technical.conv_no_online_booking']],
                ['title' => 'Malware sul sito', 'explanation' => 'Invented', 'evidence_refs' => ['security.malware_found']],
            ],
            'opportunity_rationale' => 'Le prenotazioni online riducono le telefonate.',
            'proposed_services' => [
                ['service_code' => 'booking_system', 'title' => 'Sistema di prenotazione', 'argument' => 'Prenotazioni 24/7.', 'evidence_refs' => ['signal.no_online_booking'], 'priority' => 'high'],
                ['service_code' => 'crm_development', 'title' => 'CRM', 'argument' => 'Not recommended by rules', 'evidence_refs' => ['signal.no_online_booking'], 'priority' => 'low'],
            ],
            'improvement_proposal' => 'Rifare il sito in versione responsive con prenotazione online.',
            'talking_points' => ['Prenotazioni online'], 'limitations' => ['Analisi automatica della sola homepage.'],
        ];
    }

    public function test_signals_services_dimensions_score_and_classification(): void
    {
        $company = $this->poorSiteAnalyzed();
        $a = OpportunityAnalysis::where('company_id', $company->id)->where('is_latest', true)->with(['signals', 'services'])->firstOrFail();

        $signals = $a->signals->pluck('code')->all();
        foreach (['poor_mobile_experience', 'no_online_booking', 'technical_seo_issues', 'email_domain_unprotected', 'outdated_technology', 'accessibility_issues', 'weak_content'] as $expected) {
            $this->assertContains($expected, $signals);
        }
        $this->assertNotContains('no_website', $signals);
        $this->assertNotContains('dangerous_reputation', $signals);
        $services = $a->services->pluck('code')->all();
        foreach (['booking_system', 'web_redesign', 'seo_optimization', 'domain_email_setup', 'technology_migration'] as $expected) {
            $this->assertContains($expected, $services);
        }
        $this->assertSame(['email_domain_unprotected'], $a->services->firstWhere('code', 'domain_email_setup')->signal_codes);

        // Evidence of every signal traces back to findings of a stored assessment.
        $booking = $a->signals->firstWhere('code', 'no_online_booking');
        $this->assertSame('technical.conv_no_online_booking', $booking->evidence[0]['ref']);
        $this->assertDatabaseHas('assessments', ['uuid' => $booking->evidence[0]['assessment']]);

        // Dimensions and reproducible formula.
        $f = collect($a->breakdown)->keyBy('factor');
        $this->assertEquals(90, $f['business_fit']['value']);                   // config scoring.category_fit.restaurant
        $this->assertEquals(100, $f['technical_needs']['value']);               // many signals, capped
        $this->assertEquals(100, $f['commercial_potential']['value']);
        $this->assertEquals(50, $f['contactability']['value']);                 // e-mail found 25 + phone 25 (no verification, no form, no social)
        $this->assertTrue($f['data_confidence']['available']);
        $expected = (int) round($f->sum(fn ($x) => $x['available'] ? $x['value'] * $x['weight'] : 0) / $f->sum(fn ($x) => $x['available'] ? $x['weight'] : 0));
        $this->assertSame($expected, $a->score);
        $this->assertSame(BusinessClass::of($a->score), $a->classification);
        $this->assertSame(1, $a->profile_version);
        $this->assertSame('1.0', $a->scoring_version);
        $this->assertSame(1, (int) $a->max_severity_rank); // high = most severe detected
    }

    public function test_company_without_website_and_missing_data(): void
    {
        $company = Company::factory()->withoutWebsite()->create(['business_category' => null, 'email' => null]);
        $a = app(OpportunityAnalysisService::class)->recalculate($company);

        $this->assertSame(['no_website'], $a->signals->pluck('code')->all());
        $this->assertSame(['web_development'], $a->services->pluck('code')->all());
        $f = collect($a->breakdown)->keyBy('factor');
        $this->assertFalse($f['business_fit']['available']); // unknown category is not scored
        $this->assertLessThan(100, $a->coverage);

        $withSite = Company::factory()->create(['business_category' => 'restaurant']);
        $b = app(OpportunityAnalysisService::class)->recalculate($withSite);
        $this->assertSame(0, $b->signals_count);                         // no assessment → no invented needs
        $this->assertFalse(collect($b->breakdown)->firstWhere('factor', 'technical_needs')['available']);
        $this->assertContains('no_online_booking', $b->inputs['insufficient_data']);
    }

    public function test_no_duplicates_and_recalculation_when_findings_change(): void
    {
        $company = $this->poorSiteAnalyzed();
        $count = OpportunityAnalysis::where('company_id', $company->id)->count();
        $first = OpportunityAnalysis::where('company_id', $company->id)->where('is_latest', true)->first();

        // Same inputs → same analysis returned, nothing duplicated.
        $same = app(OpportunityAnalysisService::class)->recalculate($company);
        $this->assertSame($first->id, $same->id);
        $this->assertSame($count, OpportunityAnalysis::where('company_id', $company->id)->count());

        // New technical results (problem fixed) → recalculated automatically by the AssessmentCompleted listener.
        $this->siteHtml = self::goodHtml();
        $this->runAssessment($company, 'technical');
        $latest = OpportunityAnalysis::where('company_id', $company->id)->where('is_latest', true)->first();
        $this->assertNotSame($first->id, $latest->id);
        $this->assertFalse($first->fresh()->is_latest);
        $this->assertNotContains('no_online_booking', $latest->signals()->pluck('code')->all());
        $this->assertSame(1, OpportunityAnalysis::where('company_id', $company->id)->where('is_latest', true)->count());
    }

    public function test_category_relevance_filters_services(): void
    {
        $company = $this->poorSiteAnalyzed(['business_category' => 'lawyer']);
        $a = OpportunityAnalysis::where('company_id', $company->id)->where('is_latest', true)->firstOrFail();
        $codes = $a->signals()->pluck('code')->all();
        $this->assertNotContains('no_digital_menu', $codes);
        $this->assertNotContains('no_online_booking', $codes);
        $this->assertContains('no_digital_menu', $a->inputs['not_relevant']);
        $this->assertEquals(50, collect($a->breakdown)->firstWhere('factor', 'business_fit')['value']); // default fit
    }

    public function test_api_latest_history_compliance_and_list_sorting(): void
    {
        $this->actingAsRole(Role::Analyst);
        $this->allowContact('IT');
        $company = $this->poorSiteAnalyzed();
        $other = Company::factory()->withoutWebsite()->create(['business_category' => 'restaurant']);
        app(OpportunityAnalysisService::class)->recalculate($other);

        $r = $this->getJson("/api/v1/companies/{$company->uuid}/opportunities")->assertOk();
        $r->assertJsonPath('data.latest.classification', OpportunityAnalysis::where('company_id', $company->id)->where('is_latest', true)->value('classification'))
            ->assertJsonCount(5, 'data.latest.breakdown')->assertJsonPath('data.processing', false);
        $this->assertNotEmpty($r->json('data.latest.signals.0.evidence'));
        // Compliance stays separate. Default: no legal basis required, so an e-mail on file is eligible.
        $this->assertSame('info@trattoria.example', $r->json('data.compliance.email'));
        $this->assertTrue($r->json('data.compliance.eligible'));
        // Strict mode: NOT eligible without a documented legal basis.
        config(['compliance.require_legal_basis' => true]);
        $this->assertFalse($this->getJson("/api/v1/companies/{$company->uuid}/opportunities")->json('data.compliance.eligible'));

        $list = $this->getJson('/api/v1/opportunities?sort=score&direction=desc')->assertOk()->json('data');
        $this->assertCount(2, $list);
        $this->assertGreaterThanOrEqual($list[1]['score'], $list[0]['score']);
        $bySignals = $this->getJson('/api/v1/opportunities?sort=signals')->json('data');
        $this->assertSame($company->uuid, $bySignals[0]['company']['uuid']);
        $this->getJson('/api/v1/opportunities?sort=severity')->assertOk();
        $this->getJson('/api/v1/opportunities?service=web_development')->assertJsonCount(1, 'data');
        $this->getJson('/api/v1/opportunities?sort=revenue')->assertUnprocessable();
        $this->get('/opportunities')->assertOk();
    }

    public function test_manual_recalculation_is_queued_and_tracked(): void
    {
        $this->actingAsRole(Role::Analyst);
        $company = Company::factory()->withoutWebsite()->create();
        $this->postJson("/api/v1/companies/{$company->uuid}/opportunities")->assertStatus(202);
        $this->assertDatabaseHas('tracked_processes', ['type' => 'opportunity_analysis', 'company_id' => $company->id, 'status' => 'completed']);
        $this->actingAsRole(Role::Reviewer);
        $this->postJson("/api/v1/companies/{$company->uuid}/opportunities")->assertForbidden();
    }

    public function test_ai_summary_is_traceable_and_cannot_change_scores_or_services(): void
    {
        $this->actingAsRole(Role::Analyst);
        $company = $this->poorSiteAnalyzed();
        $before = OpportunityAnalysis::where('company_id', $company->id)->where('is_latest', true)->first();

        $this->postJson("/api/v1/companies/{$company->uuid}/opportunities/ai-summary")->assertStatus(202);
        $ai = AiAnalysis::where('company_id', $company->id)->where('type', 'commercial_opportunity')->firstOrFail();
        $this->assertSame('completed', $ai->status->value);
        $result = $ai->result->result;
        $this->assertSame(['Nessuna prenotazione online'], array_column($result['problems'], 'title'));          // invented problem discarded
        $this->assertSame(['booking_system'], array_column($result['proposed_services'], 'service_code'));        // service not recommended by rules discarded
        $this->assertCount(2, $ai->result->discarded_items);
        $this->assertSame($before->id, OpportunityAnalysis::where('company_id', $company->id)->where('is_latest', true)->value('id'));
        $this->assertSame($before->score, $before->fresh()->score);
        $this->assertSame($before->id, $ai->input_reference['opportunity_analysis_id']);

        // The prompt only contains structured evidence and the compliance warning.
        Http::assertSent(function ($request) {
            if (! str_contains($request->url(), 'anthropic')) {
                return false;
            }
            $prompt = json_encode($request->data());

            return str_contains($prompt, 'signal.no_online_booking') && str_contains($prompt, 'art. 130') && ! str_contains($prompt, '<script');
        });

        $empty = Company::factory()->create();
        $this->postJson("/api/v1/companies/{$empty->uuid}/opportunities/ai-summary")->assertUnprocessable()->assertJsonPath('code', 'opportunity_required');
    }

    public function test_catalog_is_editable_by_admins_and_affects_next_analysis(): void
    {
        $this->actingAsRole(Role::Analyst);
        $this->getJson('/api/v1/opportunity-catalog')->assertOk()->assertJsonCount(count(config('commercial_opportunity.services')), 'data.services');
        $this->patchJson('/api/v1/opportunity-catalog/services/qr_menu', ['commercial_value' => 10])->assertForbidden();

        $this->actingAsRole(Role::Administrator);
        $this->postJson('/api/v1/opportunity-catalog/services', ['code' => 'google_business_profile', 'name' => 'Google Business Profile setup', 'category' => 'marketing', 'commercial_value' => 25])->assertCreated();
        $this->patchJson('/api/v1/opportunity-catalog/signals/no_website', ['services' => ['web_development', 'google_business_profile'], 'priority' => 'high'])->assertOk()->assertJsonPath('data.services.1.code', 'google_business_profile');
        $this->patchJson('/api/v1/opportunity-catalog/signals/no_website', ['rule' => ['match' => 'any', 'conditions' => [['type' => 'php', 'code' => 'x']]]])->assertUnprocessable()->assertJsonPath('code', 'invalid_rule');
        $this->postJson('/api/v1/opportunity-catalog/signals', ['code' => 'no_reviews', 'name' => 'Few reviews', 'need' => 'Reputation', 'priority' => 'low',
            'rule' => ['match' => 'all', 'conditions' => [['type' => 'fact', 'fact' => 'company.ratings_count', 'op' => 'lte', 'value' => 5]]], 'services' => ['local_seo']])->assertCreated();
        $this->assertDatabaseHas('audit_logs', ['action' => 'opportunity.signal_updated']);

        $company = Company::factory()->withoutWebsite()->create(['business_category' => 'restaurant', 'ratings_count' => 2]);
        $a = app(OpportunityAnalysisService::class)->recalculate($company);
        $this->assertEqualsCanonicalizing(['no_website', 'no_reviews'], $a->signals->pluck('code')->all());
        $this->assertContains('google_business_profile', $a->services->pluck('code')->all());

        CommercialService::where('code', 'google_business_profile')->update(['is_active' => false]);
        SignalDefinition::where('code', 'no_reviews')->update(['is_active' => false]);
        $b = app(OpportunityAnalysisService::class)->recalculate($company->fresh());
        $this->assertNotSame($a->id, $b->id); // catalog change → new analysis
        $this->assertNotContains('google_business_profile', $b->services->pluck('code')->all());
        $this->get('/opportunities/catalog')->assertOk();
    }
}

/** Helper mirroring the configured thresholds (keeps the test independent from the implementation). */
final class BusinessClass
{
    public static function of(?int $s): string
    {
        $t = config('commercial_opportunity.classification');

        return $s === null ? 'insufficient_data' : ($s >= $t['high'] ? 'high' : ($s >= $t['medium'] ? 'medium' : ($s >= $t['low'] ? 'low' : 'not_prioritized')));
    }
}
