<?php

namespace App\Modules\CommercialOpportunity\Tests\Feature;

use App\Modules\AIAnalysis\Tests\ClaudeFixtures;
use App\Modules\Assessments\Domain\Models\Assessment;
use App\Modules\Assessments\Tests\AssessmentFixtures;
use App\Modules\CommercialOpportunity\Domain\Models\OpportunityAnalysis;
use App\Modules\Core\Domain\Enums\Role;
use App\Modules\Leads\Domain\Models\Company;
use App\Modules\Outreach\Domain\Models\EmailDraft;
use App\Modules\Reports\Domain\Models\Report;
use App\Modules\WebsiteAnalysis\Domain\Models\WebsiteAnalysis;
use App\Modules\WebsiteAnalysis\Tests\PageSpeedFixtures;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Sleep;
use Tests\TestCase;

/** §13.5: lead → security → technical → signals → score → AI summary → UI → report. */
class EndToEndFlowTest extends TestCase
{
    use AssessmentFixtures, ClaudeFixtures, PageSpeedFixtures, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Sleep::fake();
        Storage::fake('local');
        Mail::fake();
        $this->fakeSecureNetwork();
        config(['ai.auto' => false]);
        Http::fake([
            'www.googleapis.com/pagespeedonline/*' => Http::response(self::psiResponse()),
            'http://www.trattoria.example*' => Http::response('', 301, ['Location' => 'https://www.trattoria.example/']),
            'https://www.trattoria.example/robots.txt' => Http::response('', 404),
            'https://www.trattoria.example/sitemap.xml' => Http::response('', 404),
            'https://www.trattoria.example/.well-known/*' => Http::response('', 404),
            'https://www.trattoria.example*' => Http::response(self::poorHtml(), 200, ['Content-Type' => 'text/html']),
            'api.anthropic.com/*' => function (Request $r) {
                $keys = array_keys($r['output_config']['format']['schema']['properties']);
                if (in_array('proposed_services', $keys, true)) {
                    return Http::response(self::claudeMessage(OpportunityAnalysisTest::commercialSummary()));
                }

                return Http::response(self::claudeMessage(in_array('not_recommended', $keys, true) ? self::aiOpportunities() : (in_array('notes', $keys, true) ? self::aiFindings() : self::aiSummary())));
            },
        ]);
    }

    public function test_complete_flow_from_lead_to_report(): void
    {
        $this->actingAsRole(Role::Analyst);
        // 1. Lead
        $uuid = $this->postJson('/api/v1/companies', [
            'name' => 'Trattoria Esempio', 'business_category' => 'restaurant', 'website' => 'https://www.trattoria.example',
            'phone' => '06 1234567', 'email' => 'info@trattoria.example', 'email_source' => 'Company website (contact page)', 'country' => 'IT', 'city' => 'Roma',
        ])->assertCreated()->json('data.uuid');
        $company = Company::where('uuid', $uuid)->firstOrFail();

        // 2-5. Run every available analysis (website → technical automatically, security, opportunity).
        $run = $this->postJson("/api/v1/companies/{$uuid}/analyses/run-all")->assertStatus(202);
        $this->assertSame('queued', $run->json('data.website_analysis.status'));
        $this->assertSame('scheduled', $run->json('data.technical.status'));
        $this->assertSame('queued', $run->json('data.security.status'));
        $this->assertSame('completed', WebsiteAnalysis::where('company_id', $company->id)->value('status')->value);
        $this->assertSame(['security', 'technical'], Assessment::where('company_id', $company->id)->orderBy('type')->pluck('type')->unique()->values()->all());
        $this->assertTrue(Assessment::where('company_id', $company->id)->get()->every(fn ($a) => $a->status->hasResults()));
        $opp = OpportunityAnalysis::where('company_id', $company->id)->where('is_latest', true)->firstOrFail();
        $this->assertGreaterThan(0, $opp->signals_count);
        $this->assertNotNull($opp->score);
        $this->assertContains('slow_website', $opp->signals()->pluck('code')->all()); // PageSpeed data reached the opportunity via the technical assessment

        // Running everything again reuses the still-valid results.
        $again = $this->postJson("/api/v1/companies/{$uuid}/analyses/run-all")->assertStatus(202);
        $this->assertSame(['reused', 'reused', 'reused'], [$again->json('data.website_analysis.status'), $again->json('data.security.status'), $again->json('data.technical.status')]);

        // 6. AI commercial summary (Claude only drafts from structured data).
        $this->postJson("/api/v1/companies/{$uuid}/opportunities/ai-summary")->assertStatus(202);
        $this->getJson("/api/v1/companies/{$uuid}/ai-analyses")->assertOk()->assertJsonPath('data.latest.commercial_opportunity.status', 'completed');

        // 7. Frontend: lead page, opportunities list, dashboard indicators.
        $this->get("/leads/{$uuid}?tab=commercial")->assertOk();
        $this->getJson("/api/v1/companies/{$uuid}/assessments/security/latest")->assertOk()->assertJsonPath('data.status', fn ($s) => in_array($s, ['completed', 'partially_completed'], true));
        $this->getJson("/api/v1/companies/{$uuid}/opportunities")->assertOk()->assertJsonPath('data.latest.uuid', $opp->uuid);
        $dash = $this->getJson('/api/v1/dashboard')->assertOk()->json('data.assessments');
        $this->assertSame(1, $dash['technically_analyzed']);
        $this->assertSame(1, $dash['with_opportunities']);
        $this->assertSame(1, array_sum($dash['opportunity_levels']));
        $this->assertNotEmpty($dash['top_services']);
        $this->assertNotEmpty($dash['top_technical_problems']);
        $this->assertSame(0, $dash['pending']);

        // 8. Consolidated report in Italian.
        $reportUuid = $this->postJson("/api/v1/companies/{$uuid}/reports", ['type' => 'consolidated', 'language' => 'it'])->assertStatus(202)->json('data.uuid');
        $report = Report::where('uuid', $reportUuid)->firstOrFail();
        $this->assertSame('ready', $report->status);
        $snapshot = $report->versions()->first()->data_snapshot;
        $this->assertNotNull($snapshot['consolidated']['security']);
        $this->assertNotNull($snapshot['consolidated']['technical']);
        $this->assertSame($opp->score, $snapshot['consolidated']['opportunity']['score']);
        $this->assertSame('La trattoria ha un sito poco adatto ai dispositivi mobili e senza prenotazioni online.', $snapshot['consolidated']['commercial_ai']['result']['summary']);
        $this->assertStringContainsString('Not a penetration test', implode(' ', $snapshot['sources']));
        Storage::disk('local')->assertExists($report->versions()->first()->file_path);
        $this->get("/reports/{$reportUuid}/download")->assertOk()->assertHeader('content-type', 'application/pdf');

        // No commercial e-mail is created or sent as a consequence of the analyses.
        $this->assertSame(0, EmailDraft::count());
        Mail::assertNothingSent();
    }

    public function test_consolidated_report_requires_some_analysis_and_works_without_website_analysis(): void
    {
        $this->actingAsRole(Role::Analyst);
        $company = Company::factory()->withoutWebsite()->create(['business_category' => 'restaurant']);
        $this->postJson("/api/v1/companies/{$company->uuid}/reports", ['type' => 'consolidated'])->assertUnprocessable()->assertJsonPath('code', 'analysis_required');

        $this->postJson("/api/v1/companies/{$company->uuid}/opportunities")->assertStatus(202);
        $uuid = $this->postJson("/api/v1/companies/{$company->uuid}/reports", ['type' => 'consolidated', 'language' => 'es'])->assertStatus(202)->json('data.uuid');
        $snap = Report::where('uuid', $uuid)->first()->versions()->first()->data_snapshot;
        $this->assertNull($snap['consolidated']['security']);
        $this->assertSame(['no_website'], array_column($snap['consolidated']['opportunity']['signals'], 'code'));
        $this->assertSame('Sin sitio web', $snap['consolidated']['opportunity']['signals'][0]['name']);
    }
}
