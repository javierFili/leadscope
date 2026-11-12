<?php

namespace App\Modules\Assessments\Tests\Feature;

use App\Modules\Assessments\Application\Services\AssessmentRunner;
use App\Modules\Assessments\Application\Services\AssessmentService;
use App\Modules\Assessments\Domain\Enums\AssessmentStatus;
use App\Modules\Assessments\Domain\Models\Assessment;
use App\Modules\Assessments\Events\AssessmentCompleted;
use App\Modules\Assessments\Jobs\RunAssessmentJob;
use App\Modules\Assessments\Tests\AssessmentFixtures;
use App\Modules\Assessments\Tests\RunsAssessments;
use App\Modules\Core\Domain\Enums\Role;
use App\Modules\Core\Domain\Models\TrackedProcess;
use App\Modules\Leads\Domain\Models\Company;
use App\Modules\SecurityAssessment\Application\Analyzers\HttpHeadersAnalyzer;
use App\Modules\SecurityAssessment\Domain\Contracts\DnsLookup;
use App\Modules\SecurityAssessment\Domain\DTOs\DnsAnswer;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use RuntimeException;
use Tests\TestCase;

class AssessmentFlowTest extends TestCase
{
    use AssessmentFixtures, RefreshDatabase, RunsAssessments;

    protected function setUp(): void
    {
        parent::setUp();
        config(['commercial_opportunity.auto_recalculate' => false]);
        $this->fakeSecureNetwork();
        Http::fake([
            'http://www.trattoria.example*' => Http::response('', 301, ['Location' => 'https://www.trattoria.example/']),
            'https://www.trattoria.example*' => Http::response(self::goodHtml(), 200, ['Content-Type' => 'text/html']),
        ]);
    }

    public function test_request_queues_job_on_analysis_queue_with_tracked_process(): void
    {
        Queue::fake();
        $this->actingAsRole(Role::Analyst);
        $company = $this->company();

        $this->postJson("/api/v1/companies/{$company->uuid}/assessments", ['type' => 'security'])->assertStatus(202)->assertJsonPath('data.status', 'pending');
        Queue::assertPushedOn('analysis', RunAssessmentJob::class);
        $process = TrackedProcess::first();
        $this->assertSame(['SecurityAssessment', 'security_assessment', 7], [$process->module, $process->type, $process->progress_total]);

        // No duplicate simultaneous assessment for the same company and type.
        $this->postJson("/api/v1/companies/{$company->uuid}/assessments", ['type' => 'security'])->assertUnprocessable()->assertJsonPath('code', 'assessment_in_progress');
        // ...but another type can run.
        $this->postJson("/api/v1/companies/{$company->uuid}/assessments", ['type' => 'technical'])->assertStatus(202);
        $this->postJson("/api/v1/companies/{$company->uuid}/assessments", ['type' => 'pentest'])->assertUnprocessable();
    }

    public function test_full_execution_api_payload_history_and_event(): void
    {
        Event::fake([AssessmentCompleted::class]);
        $this->actingAsRole(Role::Analyst);
        $company = $this->company();
        $uuid = $this->postJson("/api/v1/companies/{$company->uuid}/assessments", ['type' => 'security'])->json('data.uuid');

        $latest = $this->getJson("/api/v1/companies/{$company->uuid}/assessments/security/latest")->assertOk();
        $latest->assertJsonPath('data.uuid', $uuid)->assertJsonPath('data.status', 'completed')->assertJsonPath('data.progress.percent', 100)
            ->assertJsonCount(7, 'data.runs')->assertJsonCount(7, 'data.categories')->assertJsonCount(7, 'data.breakdown');
        $this->assertSame('detected', $latest->json('data.findings.0.status')); // problems first
        $this->getJson("/api/v1/companies/{$company->uuid}/assessments?type=security")->assertJsonCount(1, 'data');
        $this->getJson("/api/v1/assessments/{$uuid}")->assertOk()->assertJsonPath('data.type', 'security');
        $finding = Assessment::where('uuid', $uuid)->first()->findings()->first();
        $this->getJson("/api/v1/assessment-findings/{$finding->id}")->assertOk()->assertJsonPath('data.assessment', $uuid);
        $this->getJson("/api/v1/companies/{$company->uuid}/assessments/technical/latest")->assertOk()->assertJsonPath('data', null);
        Event::assertDispatched(AssessmentCompleted::class);
        $this->assertDatabaseHas('activity_logs', ['action' => 'assessment.completed']);
    }

    public function test_one_failing_analyzer_does_not_block_the_others(): void
    {
        $this->app->instance(DnsLookup::class, new class implements DnsLookup
        {
            public function query(string $name, string $type): DnsAnswer
            {
                throw new RuntimeException('resolver crashed');
            }
        });
        $a = $this->runAssessment($this->company(), 'security');

        $this->assertSame('partially_completed', $a->status->value);
        $this->assertSame('error', $a->runs->firstWhere('analyzer', 'dns_email')->status->value);
        $this->assertSame('completed', $a->runs->firstWhere('analyzer', 'tls')->status->value);
        $this->assertStringContainsString('resolver crashed', $a->error_message);
        $dns = collect($a->score_breakdown)->firstWhere('factor', 'dns_email');
        $this->assertFalse($dns['available']); // excluded from the score, coverage reduced
        $this->assertEquals(80, $a->coverage);
    }

    public function test_cancel_retry_and_compare(): void
    {
        $this->actingAsRole(Role::Analyst);
        $company = $this->company();
        Queue::fake();
        $uuid = $this->postJson("/api/v1/companies/{$company->uuid}/assessments", ['type' => 'security'])->json('data.uuid');
        $this->postJson("/api/v1/assessments/{$uuid}/cancel")->assertOk()->assertJsonPath('data.status', 'cancelled');
        $this->assertSame('cancelled', TrackedProcess::first()->status->value);
        $this->postJson("/api/v1/assessments/{$uuid}/cancel")->assertUnprocessable()->assertJsonPath('code', 'not_cancellable');

        // A cancelled job that is still delivered is a no-op.
        (new RunAssessmentJob(Assessment::where('uuid', $uuid)->value('id')))->handle(app(AssessmentRunner::class));
        $this->assertSame(0, Assessment::where('uuid', $uuid)->first()->runs()->count());

    }

    public function test_retry_creates_a_new_execution_and_compare_shows_differences(): void
    {
        $this->actingAsRole(Role::Analyst);
        $company = $this->company();
        $failed = Assessment::factory()->create(['company_id' => $company->id, 'status' => AssessmentStatus::Failed, 'score' => null]);

        $retry = $this->postJson("/api/v1/assessments/{$failed->uuid}/retry")->assertStatus(202)->json('data.uuid');
        $first = Assessment::where('uuid', $retry)->first();
        $this->assertSame('completed', $first->status->value);
        $this->assertSame('retry', $first->trigger);
        $this->postJson("/api/v1/assessments/{$retry}/retry")->assertUnprocessable()->assertJsonPath('code', 'not_retryable');

        // Second execution with a new problem → appears as "new" in the diff.
        $second = app(AssessmentService::class)->request($company, 'security');
        $second->findings()->where('code', 'tls_cert_expired')->update(['status' => 'detected', 'severity' => 'critical']);
        $diff = $this->getJson("/api/v1/assessments/{$retry}/compare/{$second->uuid}")->assertOk();
        $this->assertTrue($diff->json('data.comparable'));
        $this->assertContains('tls_cert_expired', array_column($diff->json('data.new'), 'code'));
        $this->assertSame([], $diff->json('data.resolved'));

        $other = Assessment::factory()->create(['type' => 'technical']);
        $this->getJson("/api/v1/assessments/{$retry}/compare/{$other->uuid}")->assertNotFound();
    }

    public function test_permissions_and_guards(): void
    {
        $this->actingAsRole(Role::Reviewer);
        $company = $this->company();
        $this->postJson("/api/v1/companies/{$company->uuid}/assessments", ['type' => 'security'])->assertForbidden();
        $this->getJson("/api/v1/companies/{$company->uuid}/assessments")->assertOk();

        $this->actingAsRole(Role::Analyst);
        $noWebsite = Company::factory()->withoutWebsite()->create();
        $this->postJson("/api/v1/companies/{$noWebsite->uuid}/assessments", ['type' => 'security'])->assertUnprocessable()->assertJsonPath('code', 'no_website');
    }

    public function test_reuse_of_still_valid_results(): void
    {
        $company = $this->company();
        $first = $this->runAssessment($company, 'security');
        $reused = app(AssessmentService::class)->request($company, 'security', 'run_all', reuseValid: true);
        $this->assertSame($first->id, $reused->id);

        $first->update(['expires_at' => now()->subDay()]);
        $fresh = app(AssessmentService::class)->request($company, 'security', 'run_all', reuseValid: true);
        $this->assertNotSame($first->id, $fresh->id);
        $this->assertSame(AssessmentStatus::Completed, $fresh->fresh()->status);
    }

    public function test_score_is_deterministic_and_follows_profile_weights(): void
    {
        $company = $this->company();
        $a = $this->runAssessment($company, 'security');
        $b = $this->runAssessment($company, 'security');
        $this->assertSame($a->score, $b->score);
        $this->assertSame(collect($a->score_breakdown)->pluck('value')->all(), collect($b->score_breakdown)->pluck('value')->all());

        $this->actingAsRole(Role::Administrator);
        $this->getJson('/api/v1/scoring/profiles')->assertOk()->assertJsonPath('data.security.rules.0.factor', 'tls')->assertJsonPath('data.business_opportunity.rules.1.weight', 30);
        $this->putJson('/api/v1/scoring/profiles/security', ['weights' => ['tls' => 40, 'http_headers' => 10, 'cookies' => 10, 'dns_email' => 10, 'exposure' => 10, 'mixed_content' => 10, 'reputation' => 10]])->assertOk()->assertJsonPath('data.version', 2);
        $c = $this->runAssessment($company, 'security');
        $this->assertSame(2, $c->score_profile_version);
        $this->assertSame(1, $a->fresh()->score_profile_version); // history keeps the version it was computed with
    }

    public function test_analyzer_class_can_be_used_independently(): void
    {
        $this->assertSame('http_headers', app(HttpHeadersAnalyzer::class)->key());
    }
}
