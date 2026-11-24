<?php

namespace App\Modules\TechnicalAssessment\Tests\Feature;

use App\Modules\Assessments\Domain\Models\Assessment;
use App\Modules\Assessments\Tests\AssessmentFixtures;
use App\Modules\Assessments\Tests\RunsAssessments;
use App\Modules\Core\Domain\Enums\Role;
use App\Modules\WebsiteAnalysis\Tests\PageSpeedFixtures;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Sleep;
use Tests\TestCase;

/** Scenarios of §13.3: all HTTP and PageSpeed responses are synthetic. */
class TechnicalAssessmentTest extends TestCase
{
    use AssessmentFixtures, PageSpeedFixtures, RefreshDatabase, RunsAssessments;

    private const SITEMAP = '<?xml version="1.0"?><urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9"><url><loc>https://www.trattoria.example/</loc></url><url><loc>https://www.trattoria.example/menu</loc></url></urlset>';

    protected function setUp(): void
    {
        parent::setUp();
        Sleep::fake();
        config(['anthropic.api_key' => null, 'commercial_opportunity.auto_recalculate' => false]);
        $this->fakeResolver();
    }

    /** @param array<string, mixed> $extra url pattern => response (take precedence) */
    private function fakeSite(string $html, array $extra = [], array $psiMobile = [], array $psiDesktop = []): void
    {
        Http::fake($extra + [
            'www.googleapis.com/pagespeedonline/*strategy=mobile*' => Http::response($psiMobile ?: self::psiResponse()),
            'www.googleapis.com/pagespeedonline/*strategy=desktop*' => Http::response($psiDesktop ?: self::psiResponse(['performance' => 0.81])),
            'https://www.trattoria.example/robots.txt' => Http::response("User-agent: *\nDisallow: /admin\nSitemap: https://www.trattoria.example/sitemap.xml", 200, ['Content-Type' => 'text/plain']),
            'https://www.trattoria.example/sitemap.xml' => Http::response(self::SITEMAP, 200, ['Content-Type' => 'application/xml']),
            'https://www.trattoria.example/' => Http::response($html, 200, ['Content-Type' => 'text/html']),
            'https://www.trattoria.example' => Http::response($html, 200, ['Content-Type' => 'text/html']),
            'https://www.trattoria.example/*' => Http::response('<html><body>ok</body></html>', 200, ['Content-Type' => 'text/html']),
        ]);
    }

    private function latestTechnical(int $companyId): Assessment
    {
        return Assessment::where('company_id', $companyId)->where('type', 'technical')->latest('id')->with(['runs', 'findings'])->firstOrFail();
    }

    public function test_good_site_with_pagespeed_data_reused_from_website_analysis(): void
    {
        $this->actingAsRole(Role::Analyst);
        $company = $this->company();
        $this->fakeSite(self::goodHtml());

        // The Website Analysis (PageSpeed) triggers the technical assessment automatically.
        $this->postJson("/api/v1/companies/{$company->uuid}/website-analyses")->assertStatus(202);
        $a = $this->latestTechnical($company->id);
        $this->assertSame('website_analysis', $a->trigger);
        $this->assertSame('completed', $a->status->value);
        // PageSpeed called once per strategy by WebsiteAnalysis only: the technical assessment reuses it.
        Http::assertSentCount(2 + Http::recorded()->filter(fn ($r) => ! str_contains($r[0]->url(), 'pagespeedonline'))->count());
        $this->assertSame(2, Http::recorded()->filter(fn ($r) => str_contains($r[0]->url(), 'pagespeedonline'))->count());

        $this->assertDetected($a, 'perf_mobile_slow', 'high');          // psi mobile 42
        $this->assertDetected($a, 'perf_desktop_slow', 'low');          // psi desktop 81
        $this->assertDetected($a, 'perf_lcp_slow', 'high');             // lab LCP 4.8 s
        $this->assertStatus($a, 'perf_inp_slow', 'not_available');      // no field data: never estimated
        $this->assertSame('lab', $this->byCode($a)['perf_lcp_slow']->evidence['source']);
        $this->assertNotNull($this->byCode($a)['perf_lcp_slow']->evidence['website_analysis']);

        foreach (['seo_title_missing', 'seo_meta_description_missing', 'seo_h1_missing', 'seo_canonical_missing', 'seo_open_graph_missing', 'seo_structured_data_missing', 'seo_local_business_schema_missing', 'seo_robots_txt_missing', 'seo_sitemap_missing', 'seo_noindex', 'seo_broken_links'] as $code) {
            $this->assertStatus($a, $code, 'not_detected');
        }
        foreach (['conv_no_click_to_call', 'conv_no_whatsapp', 'conv_no_contact_form', 'conv_no_online_booking', 'conv_no_digital_menu', 'conv_no_online_ordering', 'conv_no_cta', 'conv_no_opening_hours', 'conv_no_location', 'content_no_contact_info', 'content_single_language', 'mobile_viewport_missing', 'a11y_form_labels', 'a11y_lang_missing'] as $code) {
            $this->assertStatus($a, $code, 'not_detected');
        }
        $this->assertDetected($a, 'a11y_contrast', 'medium'); // Lighthouse color-contrast audit failed in the fixture
        $tech = $a->runs->firstWhere('analyzer', 'technology')->data;
        $this->assertContains('Google Analytics', $tech['probable']);
        $sitemap = $a->runs->firstWhere('analyzer', 'seo')->data['sitemap'];
        $this->assertSame(2, $sitemap['entries']);
    }

    public function test_poor_site_without_metadata_and_conversion_paths(): void
    {
        $company = $this->company();
        $this->fakeSite(self::poorHtml(), [
            'https://www.trattoria.example/robots.txt' => Http::response('', 404),
            'https://www.trattoria.example/sitemap.xml' => Http::response('', 404),
            'https://www.trattoria.example/wp-content/*' => Http::response('', 404),
        ]);
        $a = $this->runAssessment($company, 'technical');

        $this->assertSame('completed', $a->status->value);
        $this->assertSame('not_available', $a->runs->firstWhere('analyzer', 'performance')->status->value); // no PageSpeed: not invented
        $this->assertStatus($a, 'perf_pagespeed', 'not_available');
        $this->assertDetected($a, 'seo_meta_description_missing', 'medium');
        $this->assertDetected($a, 'seo_h1_missing', 'medium');
        $this->assertDetected($a, 'seo_title_length', 'low');
        $this->assertDetected($a, 'seo_images_without_alt', 'medium');
        $this->assertDetected($a, 'seo_robots_txt_missing', 'low');
        $this->assertDetected($a, 'seo_sitemap_missing', 'low');
        $this->assertDetected($a, 'seo_structured_data_missing', 'low');
        $this->assertDetected($a, 'seo_local_business_schema_missing', 'medium');
        $this->assertDetected($a, 'seo_broken_links', 'medium');
        $this->assertDetected($a, 'mobile_viewport_missing', 'high');
        $this->assertDetected($a, 'mobile_fixed_width', 'low');
        $this->assertDetected($a, 'a11y_images_alt', 'medium');
        $this->assertDetected($a, 'a11y_form_labels', 'medium');
        $this->assertDetected($a, 'a11y_lang_missing', 'medium');
        $this->assertDetected($a, 'a11y_unnamed_controls', 'medium');
        $this->assertDetected($a, 'content_no_contact_info', 'high');
        $this->assertDetected($a, 'content_thin', 'medium');
        $this->assertDetected($a, 'conv_no_click_to_call', 'medium');
        $this->assertDetected($a, 'conv_no_online_booking', 'medium');
        $this->assertDetected($a, 'conv_no_digital_menu', 'low'); // menu only as PDF
        $this->assertDetected($a, 'conv_no_cta', 'medium');
        $this->assertDetected($a, 'tech_outdated_version', 'low'); // jQuery 1.12.4 (sourced rule)
        $this->assertStatus($a, 'a11y_contrast', 'not_available');
        $tech = $a->runs->firstWhere('analyzer', 'technology')->data;
        $this->assertContains('WordPress', $tech['confirmed']);
        $this->assertLessThan(60, $a->score);
        $this->assertLessThan(100, $a->coverage);
    }

    public function test_noindex_robots_blocking_and_invalid_sitemap(): void
    {
        $html = str_replace('<head>', '<head><meta name="robots" content="noindex,nofollow">', self::goodHtml());
        $this->fakeSite($html, [
            'https://www.trattoria.example/robots.txt' => Http::response("User-agent: *\nDisallow: /", 200, ['Content-Type' => 'text/plain']),
            'https://www.trattoria.example/sitemap.xml' => Http::response('<html>not a sitemap</html>', 200, ['Content-Type' => 'text/xml']),
        ]);
        $a = $this->runAssessment($this->company(), 'technical');
        $this->assertDetected($a, 'seo_noindex', 'critical');
        $this->assertDetected($a, 'seo_robots_blocks_all', 'high');
        $this->assertDetected($a, 'seo_sitemap_missing', 'low');
        $this->assertStringContainsString('could not be parsed', $this->byCode($a)['seo_sitemap_missing']->description);
    }

    public function test_incomplete_pagespeed_results_mobile_failed(): void
    {
        $this->actingAsRole(Role::Analyst);
        $company = $this->company();
        $this->fakeSite(self::goodHtml(), [
            'www.googleapis.com/pagespeedonline/*strategy=mobile*' => Http::response(['error' => ['message' => 'Lighthouse returned error: NO_FCP']], 400),
        ], psiDesktop: self::psiResponse(['performance' => 0.95], ['largest-contentful-paint' => 1500, 'cumulative-layout-shift' => 0.01, 'first-contentful-paint' => 900, 'server-response-time' => 200]));
        $this->postJson("/api/v1/companies/{$company->uuid}/website-analyses")->assertStatus(202);
        $a = $this->latestTechnical($company->id);

        $this->assertStatus($a, 'perf_mobile_slow', 'not_available');
        $this->assertStatus($a, 'perf_desktop_slow', 'not_detected');
        $this->assertStatus($a, 'perf_lcp_slow', 'not_available'); // desktop lab data is not presented as mobile
        $this->assertSame('partial', $a->runs->firstWhere('analyzer', 'performance')->data['status']);
    }

    public function test_category_relevance_marks_non_applicable_checks(): void
    {
        $this->fakeSite(self::poorHtml());
        $a = $this->runAssessment($this->company(['business_category' => 'lawyer']), 'technical');
        $this->assertStatus($a, 'conv_no_online_booking', 'not_applicable');
        $this->assertNull($this->byCode($a)->get('conv_no_digital_menu'));
        $this->assertNull($this->byCode($a)->get('conv_no_online_ordering'));
    }

    public function test_homepage_unreachable_marks_analyzers_unavailable(): void
    {
        Http::fake(['*' => Http::response('', 503)]);
        $a = $this->runAssessment($this->company(), 'technical');
        $this->assertDetected($a, 'seo_http_error', 'high');
        $this->assertSame('not_available', $a->runs->firstWhere('analyzer', 'accessibility')->status->value);
        $this->assertSame(0, $a->findings->where('category', 'conversion')->where('status.value', 'detected')->count());
    }

    public function test_gdpr_indicators_detected_on_a_site_with_trackers_and_no_privacy_texts(): void
    {
        $company = $this->company();
        // goodHtml(): Google Analytics, a contact form without notice, no privacy/cookie links, no banner.
        $withCookie = Http::response(self::goodHtml(), 200, ['Content-Type' => 'text/html', 'Set-Cookie' => '_ga=GA1.1.1; Path=/']);
        $this->fakeSite(self::goodHtml(), ['https://www.trattoria.example/' => $withCookie, 'https://www.trattoria.example' => $withCookie]);
        $a = $this->runAssessment($company, 'technical');

        $this->assertDetected($a, 'gdpr_no_privacy_policy', 'medium');
        $this->assertDetected($a, 'gdpr_trackers_without_consent', 'high');
        $this->assertDetected($a, 'gdpr_tracking_cookie_before_consent', 'high');
        $this->assertDetected($a, 'gdpr_no_cookie_policy', 'low');
        $this->assertDetected($a, 'gdpr_form_without_privacy_notice', 'medium');
        $this->assertStatus($a, 'gdpr_privacy_policy_outdated', 'not_applicable');
        $this->assertContains('Google Analytics', $a->runs->firstWhere('analyzer', 'gdpr')->data['trackers']);
    }

    public function test_gdpr_compliant_site_passes_and_policy_content_is_checked(): void
    {
        $company = $this->company();
        $html = str_replace(
            ['</head>', '<button>Invia</button></form>', '</footer>'],
            ['<script src="https://cdn.iubenda.com/cs/iubenda_cs.js"></script></head>', '<label><input type="checkbox" name="privacy"> Ho letto l\'informativa privacy</label><button>Invia</button></form>', '<a href="/privacy-policy">Privacy policy</a> <a href="/cookie-policy">Cookie policy</a></footer>'],
            self::goodHtml(),
        );
        $this->fakeSite($html, ['https://www.trattoria.example/privacy-policy' => Http::response('<html><body><h1>Informativa</h1><p>Ai sensi del Regolamento (UE) 2016/679 (GDPR), il titolare del trattamento è...</p></body></html>', 200, ['Content-Type' => 'text/html'])]);
        $a = $this->runAssessment($company, 'technical');

        foreach (['gdpr_no_privacy_policy', 'gdpr_trackers_without_consent', 'gdpr_tracking_cookie_before_consent', 'gdpr_no_cookie_policy', 'gdpr_form_without_privacy_notice', 'gdpr_privacy_policy_outdated'] as $code) {
            $this->assertSame('not_detected', $a->findings->firstWhere('code', $code)?->status->value, $code);
        }
        $this->assertContains('iubenda', $a->runs->firstWhere('analyzer', 'gdpr')->data['consent_tools']);
    }
}
