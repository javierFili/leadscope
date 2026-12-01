<?php

namespace App\Modules\Reports\Tests\Feature;

use App\Modules\AIAnalysis\Tests\ClaudeFixtures;
use App\Modules\Core\Domain\Enums\Role;
use App\Modules\Leads\Domain\Models\Company;
use App\Modules\Reports\Domain\Models\Report;
use App\Modules\Reports\Jobs\GenerateReportJob;
use App\Modules\Settings\Application\SettingsRepository;
use App\Modules\WebsiteAnalysis\Tests\PageSpeedFixtures;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Sleep;
use Tests\TestCase;

class ReportGenerationTest extends TestCase
{
    use ClaudeFixtures, PageSpeedFixtures, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Sleep::fake();
        Storage::fake('local');
        $this->fakeDns();
        config(['anthropic.api_key' => null]); // reports must also work without AI
    }

    private function analyzedCompany(): Company
    {
        $company = Company::factory()->create(['website' => 'https://www.trattoria.example', 'website_domain' => 'trattoria.example']);
        $this->fakeWebsiteAndPageSpeed();
        $this->postJson("/api/v1/companies/{$company->uuid}/website-analyses")->assertStatus(202);

        return $company;
    }

    public function test_generates_pdf_versions_with_snapshot_and_downloads(): void
    {
        $this->actingAsRole(Role::Analyst);
        $company = $this->analyzedCompany();

        $uuid = $this->postJson("/api/v1/companies/{$company->uuid}/reports", ['type' => 'website_analysis', 'language' => 'it'])->assertStatus(202)->json('data.uuid');

        $report = Report::where('uuid', $uuid)->first();
        $this->assertSame(['ready', 1], [$report->status, $report->current_version]);
        $version = $report->versions()->first();
        Storage::disk('local')->assertExists($version->file_path);
        $this->assertStringStartsWith('%PDF', Storage::disk('local')->get($version->file_path));
        $this->assertSame($company->name, $version->data_snapshot['company']['name']);
        $this->assertSame(42, $version->data_snapshot['analysis']['strategies']['mobile']['scores']['performance']);
        $this->assertNotEmpty($version->data_snapshot['findings']);
        $this->assertNull($version->data_snapshot['ai']['executive_summary']);

        // second generation keeps history and the old snapshot
        $this->postJson("/api/v1/companies/{$company->uuid}/reports", ['type' => 'website_analysis', 'language' => 'it'])->assertStatus(202);
        $this->assertSame(2, $report->fresh()->current_version);
        $this->assertSame(2, $report->versions()->count());

        $this->get("/reports/{$uuid}/download?version=1")->assertOk()->assertHeader('content-type', 'application/pdf');
        $this->get("/reports/{$uuid}/download?version=9")->assertNotFound();
        $this->getJson("/api/v1/companies/{$company->uuid}/reports")->assertJsonPath('data.0.versions.0.version', 2);
        $this->assertDatabaseHas('activity_logs', ['action' => 'report.downloaded']);
    }

    public function test_business_opportunity_report_includes_ai_content_when_available(): void
    {
        config(['anthropic.api_key' => 'test-anthropic-key']);
        $this->actingAsRole(Role::Analyst);
        // Automatic AI after the website analysis is off by default since LeadScope 2.0 (cost control).
        app(SettingsRepository::class)->updateGroup('ai', ['auto_run_after_website_analysis' => true]);
        $company = Company::factory()->create(['website' => 'https://www.trattoria.example', 'website_domain' => 'trattoria.example']);
        Http::fake([
            'www.googleapis.com/pagespeedonline/*' => Http::response(self::psiResponse()),
            'www.trattoria.example*' => Http::response(self::homepageHtml(), 200, ['Content-Type' => 'text/html']),
            'api.anthropic.com/*' => function ($r) {
                $keys = array_keys($r['output_config']['format']['schema']['properties']);

                return Http::response(self::claudeMessage(in_array('summary', $keys) ? self::aiSummary() : (in_array('not_recommended', $keys) ? self::aiOpportunities() : self::aiFindings())));
            },
        ]);
        $this->postJson("/api/v1/companies/{$company->uuid}/website-analyses")->assertStatus(202);

        $uuid = $this->postJson("/api/v1/companies/{$company->uuid}/reports", ['type' => 'business_opportunity', 'language' => 'it'])->json('data.uuid');
        $snapshot = Report::where('uuid', $uuid)->first()->versions()->first()->data_snapshot;
        $this->assertSame('Il sito è lento su mobile.', $snapshot['ai']['executive_summary']['result']['summary']);
        $this->assertCount(2, $snapshot['ai']['opportunities']['result']['opportunities']);
        $this->assertStringContainsString('Anthropic Claude', implode(' ', $snapshot['sources']));
    }

    public function test_requires_analysis_permission_and_no_duplicate_generation(): void
    {
        $this->actingAsRole(Role::Analyst);
        $company = Company::factory()->create();
        $this->postJson("/api/v1/companies/{$company->uuid}/reports", ['type' => 'website_analysis'])->assertUnprocessable()->assertJsonPath('code', 'analysis_required');
        $this->postJson("/api/v1/companies/{$company->uuid}/reports", ['type' => 'nope'])->assertUnprocessable();

        $company = $this->analyzedCompany();
        Queue::fake();
        $this->postJson("/api/v1/companies/{$company->uuid}/reports", ['type' => 'executive_summary'])->assertStatus(202);
        Queue::assertPushedOn('reports', GenerateReportJob::class);
        $this->postJson("/api/v1/companies/{$company->uuid}/reports", ['type' => 'executive_summary'])->assertUnprocessable()->assertJsonPath('code', 'report_in_progress');

        $this->actingAsRole(Role::Reviewer);
        $this->postJson("/api/v1/companies/{$company->uuid}/reports", ['type' => 'website_analysis'])->assertForbidden();
        $this->getJson('/api/v1/reports')->assertOk();
        $this->get('/reports')->assertOk();
    }

    public function test_job_failure_is_recorded(): void
    {
        $this->actingAsRole(Role::Analyst);
        $company = $this->analyzedCompany();
        Queue::fake();
        $uuid = $this->postJson("/api/v1/companies/{$company->uuid}/reports", ['type' => 'executive_summary'])->json('data.uuid');
        $report = Report::where('uuid', $uuid)->first();

        $job = new GenerateReportJob($report->id);
        $job->processId = $report->tracked_process_id;
        $job->failed(new \RuntimeException('Disk full'));

        $this->assertSame(['failed', 'Disk full'], [$report->fresh()->status, $report->fresh()->error_message]);
        $this->assertDatabaseHas('tracked_processes', ['id' => $report->tracked_process_id, 'status' => 'failed']);
    }
}
