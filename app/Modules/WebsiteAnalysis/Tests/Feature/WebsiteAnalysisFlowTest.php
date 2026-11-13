<?php

namespace App\Modules\WebsiteAnalysis\Tests\Feature;

use App\Modules\Core\Domain\Enums\Role;
use App\Modules\Core\Domain\Models\TrackedProcess;
use App\Modules\Leads\Domain\Enums\ContactType;
use App\Modules\Leads\Domain\Models\Company;
use App\Modules\WebsiteAnalysis\Application\Security\SafeHttpFetcher;
use App\Modules\WebsiteAnalysis\Application\Services\HomepageInspector;
use App\Modules\WebsiteAnalysis\Domain\Exceptions\UnsafeUrlException;
use App\Modules\WebsiteAnalysis\Domain\Models\WebsiteAnalysis;
use App\Modules\WebsiteAnalysis\Events\WebsiteAnalysisCompleted;
use App\Modules\WebsiteAnalysis\Jobs\FinalizeWebsiteAnalysisJob;
use App\Modules\WebsiteAnalysis\Jobs\PrepareWebsiteAnalysisJob;
use App\Modules\WebsiteAnalysis\Jobs\RunPageSpeedStrategyJob;
use App\Modules\WebsiteAnalysis\Tests\PageSpeedFixtures;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Sleep;
use Tests\TestCase;

class WebsiteAnalysisFlowTest extends TestCase
{
    use PageSpeedFixtures, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Sleep::fake();
        $this->fakeDns();
        // This module is tested in isolation: the automatic AI pipeline (AIAnalysis listener) stays off.
        config(['anthropic.api_key' => null]);
    }

    private function company(array $attrs = []): Company
    {
        return Company::factory()->create(['website' => 'https://www.trattoria.example', 'website_domain' => 'trattoria.example'] + $attrs);
    }

    public function test_request_dispatches_job_chain_on_analysis_queue(): void
    {
        Bus::fake();
        $this->actingAsRole(Role::Analyst);
        $company = $this->company();

        $this->postJson("/api/v1/companies/{$company->uuid}/website-analyses")->assertStatus(202);

        Bus::assertChained([PrepareWebsiteAnalysisJob::class, RunPageSpeedStrategyJob::class, RunPageSpeedStrategyJob::class, FinalizeWebsiteAnalysisJob::class]);
        $this->assertSame(4, TrackedProcess::first()->progress_total);
    }

    public function test_full_analysis_mobile_and_desktop(): void
    {
        Event::fake([WebsiteAnalysisCompleted::class]);
        $this->actingAsRole(Role::Analyst);
        $company = $this->company();
        $this->fakeWebsiteAndPageSpeed();

        $uuid = $this->postJson("/api/v1/companies/{$company->uuid}/website-analyses")->assertStatus(202)->json('data.uuid');

        $analysis = WebsiteAnalysis::where('uuid', $uuid)->first();
        $this->assertSame('completed', $analysis->status->value);
        $this->assertSame(['mobile', 'desktop'], $analysis->runs()->orderBy('id')->pluck('strategy')->all());
        $mobile = $analysis->runs()->where('strategy', 'mobile')->first();
        $this->assertSame(42, $mobile->performance_score);
        $this->assertSame(81, $analysis->runs()->where('strategy', 'desktop')->value('performance_score'));
        $this->assertSame(0, $mobile->metrics()->where('source', 'field')->count());
        $this->assertTrue($analysis->homepage_signals['https']);
        $this->assertSame('Trattoria Esempio — Roma', $analysis->homepage_signals['title']);
        $codes = $analysis->findings()->pluck('code')->all();
        $this->assertContains('perf_mobile_low', $codes);
        $this->assertContains('seo_meta_description', $codes);
        $this->assertContains('contact_no_tel_link', $codes);
        $this->assertNotNull($company->fresh()->last_analyzed_at);
        $process = TrackedProcess::find($analysis->tracked_process_id);
        $this->assertSame(['completed', 4], [$process->status->value, $process->progress_current]);
        Event::assertDispatched(WebsiteAnalysisCompleted::class);

        // API payloads
        $this->getJson("/api/v1/website-analyses/{$uuid}")->assertOk()->assertJsonPath('data.evidence.strategies.mobile.scores.performance', 42)->assertJsonPath('data.progress.percent', 100);
        $this->getJson("/api/v1/companies/{$company->uuid}/findings")->assertOk()->assertJsonPath('data.findings.0.severity', 'high');
        $this->getJson("/api/v1/companies/{$company->uuid}/website-analyses")->assertJsonCount(1, 'data');
    }

    public function test_desktop_failure_gives_partial_analysis(): void
    {
        $this->actingAsRole(Role::Analyst);
        $company = $this->company();
        Http::fake([
            'www.googleapis.com/pagespeedonline/*strategy=mobile*' => Http::response(self::psiResponse()),
            'www.googleapis.com/pagespeedonline/*strategy=desktop*' => Http::response(['error' => ['message' => 'Lighthouse returned error: FAILED_DOCUMENT_REQUEST']], 400),
            'www.trattoria.example*' => Http::response(self::homepageHtml(), 200, ['Content-Type' => 'text/html']),
        ]);

        $uuid = $this->postJson("/api/v1/companies/{$company->uuid}/website-analyses")->json('data.uuid');

        $analysis = WebsiteAnalysis::where('uuid', $uuid)->first();
        $this->assertSame('partial', $analysis->status->value);
        $this->assertSame('failed', $analysis->runs()->where('strategy', 'desktop')->value('status'));
        $this->assertStringContainsString('desktop', $analysis->error_message);
    }

    public function test_redirect_to_private_network_fails_before_calling_pagespeed(): void
    {
        $this->actingAsRole(Role::Analyst);
        $company = $this->company();
        Http::fake(['www.trattoria.example*' => Http::response('', 302, ['Location' => 'http://127.0.0.1/admin'])]);

        $uuid = $this->postJson("/api/v1/companies/{$company->uuid}/website-analyses")->json('data.uuid');

        $analysis = WebsiteAnalysis::where('uuid', $uuid)->first();
        $this->assertSame('failed', $analysis->status->value);
        $this->assertStringContainsString('private or reserved', $analysis->error_message);
        Http::assertNotSent(fn ($r) => str_contains($r->url(), 'pagespeedonline'));
        $this->assertNull($company->fresh()->last_analyzed_at);
    }

    public function test_safe_fetcher_follows_and_revalidates_redirects(): void
    {
        Http::fake([
            'http://www.trattoria.example*' => Http::response('', 301, ['Location' => 'https://www.trattoria.example/home']),
            'https://www.trattoria.example*' => Http::response(self::homepageHtml(tel: true, form: true), 200, ['Content-Type' => 'text/html; charset=utf-8', 'X-Content-Type-Options' => 'nosniff']),
        ]);
        $page = app(SafeHttpFetcher::class)->fetch('http://www.trattoria.example/');
        $this->assertSame('https://www.trattoria.example/home', $page->finalUrl);
        $this->assertCount(1, $page->redirects);

        $signals = app(HomepageInspector::class)->inspect($page);
        $this->assertTrue($signals['http_redirects_to_https']);
        $this->assertFalse($signals['hsts']);
        $this->assertSame(1, $signals['tel_links']);
        $this->assertSame(1, $signals['forms']);
        $this->assertSame(1, $signals['images_without_alt']);
        $this->assertTrue($signals['viewport_meta']);
    }

    public function test_redirect_loops_are_cut(): void
    {
        Http::fake(['www.trattoria.example*' => Http::response('', 302, ['Location' => '/again'])]);
        $this->expectException(UnsafeUrlException::class);
        $this->expectExceptionMessage('too many redirects');
        app(SafeHttpFetcher::class)->fetch('https://www.trattoria.example/');
    }

    public function test_guards_and_permissions(): void
    {
        Bus::fake();
        $this->actingAsRole(Role::Reviewer);
        $company = $this->company();
        $this->postJson("/api/v1/companies/{$company->uuid}/website-analyses")->assertForbidden();
        $this->getJson("/api/v1/companies/{$company->uuid}/website-analyses")->assertOk();

        $this->actingAsRole(Role::Analyst);
        $noWebsite = Company::factory()->withoutWebsite()->create();
        $this->postJson("/api/v1/companies/{$noWebsite->uuid}/website-analyses")->assertUnprocessable()->assertJsonPath('code', 'no_website');

        $this->postJson("/api/v1/companies/{$company->uuid}/website-analyses")->assertStatus(202);
        $this->postJson("/api/v1/companies/{$company->uuid}/website-analyses")->assertUnprocessable()->assertJsonPath('code', 'analysis_in_progress');

        config(['pagespeed.api_key' => null]);
        $other = $this->company();
        $this->postJson("/api/v1/companies/{$other->uuid}/website-analyses")->assertUnprocessable()->assertJsonPath('code', 'provider_not_configured');
    }

    public function test_compare_two_executions(): void
    {
        $this->actingAsRole(Role::Analyst);
        $company = $this->company();
        // Earlier fakes take precedence in Http::fake, so use sequences for the two executions.
        Http::fake([
            'www.googleapis.com/pagespeedonline/*strategy=mobile*' => Http::sequence()->push(self::psiResponse())->push(self::psiResponse(['performance' => 0.9], ['largest-contentful-paint' => 2000])),
            'www.googleapis.com/pagespeedonline/*strategy=desktop*' => Http::response(self::psiResponse(['performance' => 0.81])),
            'www.trattoria.example*' => Http::response(self::homepageHtml(), 200, ['Content-Type' => 'text/html']),
        ]);
        $first = $this->postJson("/api/v1/companies/{$company->uuid}/website-analyses")->json('data.uuid');
        $second = $this->postJson("/api/v1/companies/{$company->uuid}/website-analyses")->json('data.uuid');

        $rows = collect($this->getJson("/api/v1/website-analyses/{$first}/compare/{$second}")->assertOk()->json('data.rows'))->keyBy('label');
        $this->assertSame('better', $rows['mobile · performance score']['trend']);
        $this->assertEquals(48, $rows['mobile · performance score']['delta']);
        $this->assertSame('better', $rows['mobile · lab · LCP']['trend']);
        $this->get("/website-analyses/compare/{$first}/{$second}")->assertOk();
    }

    private function fakeSite(string $homepage, array $pages = []): void
    {
        $fakes = [
            'www.googleapis.com/pagespeedonline/*' => Http::response(self::psiResponse()),
        ];
        foreach ($pages as $path => $html) {
            $fakes["www.trattoria.example/{$path}*"] = Http::response($html, 200, ['Content-Type' => 'text/html']);
        }
        Http::fake($fakes + ['www.trattoria.example*' => Http::response($homepage, 200, ['Content-Type' => 'text/html'])]);
    }

    public function test_vat_number_and_email_are_read_from_the_contact_page_when_missing(): void
    {
        Event::fake([WebsiteAnalysisCompleted::class]);
        $this->actingAsRole(Role::Analyst);
        $company = $this->company();
        $this->fakeSite(
            '<html><body><h1>Trattoria</h1><a href="/contatti">Contatti</a></body></html>',
            ['contatti' => '<html><body><a href="mailto:info@trattoria.example">Scrivici</a><footer>Trattoria Srl - P.IVA 01234567897</footer></body></html>'],
        );

        $this->postJson("/api/v1/companies/{$company->uuid}/website-analyses")->assertStatus(202);

        $company->refresh();
        $this->assertSame('01234567897', $company->vat_number);
        $this->assertSame(['website', 'https://www.trattoria.example/contatti'], [$company->vat_source, $company->vat_source_reference]);
        $this->assertNotNull($company->vat_found_at);
        $this->assertSame('info@trattoria.example', $company->email);
        $contact = $company->contacts()->where('type', ContactType::Email)->sole();
        $this->assertSame(['website', 'https://www.trattoria.example/contatti', true], [$contact->source, $contact->source_reference, $contact->is_primary]);
        $this->assertNull($contact->verified_at); // found, not verified: Compliance still decides eligibility
        $this->getJson("/api/v1/companies/{$company->uuid}")->assertOk()->assertJsonPath('data.vat_number', '01234567897');
    }

    public function test_existing_vat_number_and_email_are_never_overwritten(): void
    {
        Event::fake([WebsiteAnalysisCompleted::class]); // assessments triggered afterwards read other pages
        $this->actingAsRole(Role::Analyst);
        $company = $this->company(['vat_number' => '12345678903', 'vat_source' => 'manual']);
        $company->contacts()->create(['type' => ContactType::Email, 'value' => 'owner@gmail.com', 'normalized_value' => 'owner@gmail.com', 'source' => 'google_places', 'is_primary' => true]);
        $this->fakeSite('<html><body><a href="mailto:info@trattoria.example">x</a><a href="/contatti">Contatti</a> P.IVA 01234567897</body></html>');

        $this->postJson("/api/v1/companies/{$company->uuid}/website-analyses")->assertStatus(202);

        $company->refresh();
        $this->assertSame(['12345678903', 'manual'], [$company->vat_number, $company->vat_source]);
        $this->assertSame(['owner@gmail.com'], $company->contacts()->pluck('normalized_value')->all());
        Http::assertNotSent(fn ($request) => str_contains($request->url(), '/contatti'));
    }

    public function test_site_without_details_leaves_them_missing(): void
    {
        $this->actingAsRole(Role::Analyst);
        $company = $this->company();
        $this->fakeSite(self::homepageHtml());

        $uuid = $this->postJson("/api/v1/companies/{$company->uuid}/website-analyses")->assertStatus(202)->json('data.uuid');

        $this->assertSame('completed', WebsiteAnalysis::where('uuid', $uuid)->value('status')->value);
        $this->assertNull($company->fresh()->vat_number);
        $this->assertSame(0, $company->contacts()->count());
    }
}
